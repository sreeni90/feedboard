<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Enums\Role;
use App\Mail\SubscriptionUpdateMail;
use App\Models\Board;
use App\Models\Comment;
use App\Models\GitHubConnection;
use App\Models\GitHubLink;
use App\Models\GitHubOutboxItem;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\Subscriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 0.2.0: GitHub issue sync. GitHub itself is replaced by Http::fake (the REST API) and by
 * signed requests to the webhook route; nothing here talks to the real GitHub.
 */
class GitHubSyncTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.github.test';

    private const TOKEN = 'github_pat_TESTTOKEN1234567890abcd';

    private Board $board;

    private Post $post;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['feedboard.github.api_url' => self::API]);
        Mail::fake();
        Http::preventStrayRequests();
        $this->board = Board::factory()->create(['title' => 'Ideas']);
        $this->post = Post::factory()->approved()->create(['board_id' => $this->board->id, 'title' => 'Dark mode']);
        $this->manager = $this->memberOf($this->board->workspace, Role::Manager);
    }

    private function connect(array $attributes = []): GitHubConnection
    {
        return GitHubConnection::query()->create($attributes + [
            'board_id' => $this->board->id,
            'repository' => 'acme/app',
            'repository_private' => false,
            'token_encrypted' => self::TOKEN,
            'token_hint' => 'abcd',
            'webhook_key' => Str::random(32),
            'webhook_secret_encrypted' => 'webhook-secret',
            'sync_status' => true,
            'sync_comments' => true,
        ]);
    }

    private function link(GitHubConnection $connection, int $number = 42): GitHubLink
    {
        return GitHubLink::query()->create([
            'post_id' => $this->post->id, 'github_connection_id' => $connection->id, 'issue_number' => $number,
            'issue_url' => 'https://github.com/acme/app/issues/'.$number, 'issue_state' => 'open',
        ]);
    }

    private function hook(GitHubConnection $connection, string $event, array $payload, ?string $secret = null, ?string $delivery = null)
    {
        $body = json_encode($payload + ['repository' => ['full_name' => 'acme/app']]);

        return $this->call('POST', route('github.webhook', $connection->webhook_key), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GITHUB_EVENT' => $event,
            'HTTP_X_GITHUB_DELIVERY' => $delivery ?? (string) Str::uuid(),
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret ?? $connection->webhookSecret()),
        ], $body);
    }

    private function editUrl(): string
    {
        return route('manage.github.update', [$this->board->workspace->slug, $this->board->id]);
    }

    public function test_connecting_checks_the_token_with_github_and_never_shows_it_again(): void
    {
        Http::fake([self::API.'/repos/acme/app' => Http::response(['full_name' => 'Acme/App', 'private' => true])]);

        $this->actingAs($this->manager)->put($this->editUrl(), ['repository' => 'not a repo', 'token' => self::TOKEN])->assertSessionHasErrors('repository');
        $this->actingAs($this->manager)->put($this->editUrl(), ['repository' => 'acme/app'])->assertSessionHasErrors('token');

        $response = $this->actingAs($this->manager)->put($this->editUrl(), ['repository' => 'acme/app', 'token' => self::TOKEN, 'sync_status' => 1, 'sync_comments' => 1]);
        $response->assertStatus(303)->assertSessionHas('github_secret');
        $secret = $response->getSession()->get('github_secret');

        $connection = GitHubConnection::query()->firstOrFail();
        $this->assertSame('Acme/App', $connection->repository);
        $this->assertTrue($connection->repository_private);
        $this->assertSame(self::TOKEN, $connection->token());
        $this->assertSame($secret, $connection->webhookSecret());
        // Encrypted at rest.
        $this->assertStringNotContainsString(self::TOKEN, (string) $connection->getRawOriginal('token_encrypted'));
        $this->assertStringNotContainsString($secret, (string) $connection->getRawOriginal('webhook_secret_encrypted'));

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer '.self::TOKEN) && $r->hasHeader('X-GitHub-Api-Version'));

        // The secret is shown once; the token never.
        $edit = route('manage.boards.edit', [$this->board->workspace->slug, $this->board->id]);
        $this->actingAs($this->manager)->get($edit)->assertOk()->assertSee($secret)->assertSee($connection->webhookUrl())->assertSee('ending in abcd')->assertDontSee(self::TOKEN);
        $this->actingAs($this->manager)->get($edit)->assertOk()->assertDontSee($secret)->assertDontSee(self::TOKEN);

        // Toggles change without a new token.
        $this->actingAs($this->manager)->put($this->editUrl(), ['repository' => 'Acme/App', 'sync_status' => 0, 'sync_comments' => 1])->assertStatus(303);
        $this->assertFalse($connection->fresh()->sync_status);
        $this->assertSame(self::TOKEN, $connection->fresh()->token());
    }

    public function test_a_token_github_refuses_saves_nothing_and_members_cannot_connect(): void
    {
        Http::fake([self::API.'/repos/acme/app' => Http::response(['message' => 'Bad credentials'], 401)]);

        $this->actingAs($this->manager)->put($this->editUrl(), ['repository' => 'acme/app', 'token' => 'wrong'])
            ->assertSessionHasErrors(['token' => 'GitHub did not accept the token. It may have expired or been revoked.']);
        $this->assertSame(0, GitHubConnection::query()->count());

        $member = $this->memberOf($this->board->workspace, Role::Member);
        $this->actingAs($member)->put($this->editUrl(), ['repository' => 'acme/app', 'token' => self::TOKEN])->assertForbidden();
    }

    public function test_the_webhook_refuses_anything_without_a_valid_signature(): void
    {
        $connection = $this->connect();
        $this->link($connection);
        $closed = ['action' => 'closed', 'issue' => ['number' => 42, 'state' => 'closed', 'state_reason' => 'completed', 'title' => 'Dark mode']];

        $this->hook($connection, 'issues', $closed, 'wrong-secret')->assertStatus(401);
        $this->call('POST', route('github.webhook', $connection->webhook_key), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_GITHUB_EVENT' => 'issues', 'HTTP_X_GITHUB_DELIVERY' => 'abc'], json_encode($closed))
            ->assertStatus(401);
        $this->postJson(route('github.webhook', Str::random(32)), $closed)->assertNotFound();
        $this->assertSame(PostStatus::Open, $this->post->fresh()->status);
        $this->assertDatabaseCount('github_events', 0);

        config(['feedboard.github.max_webhook_kilobytes' => 1]);
        $this->hook($connection, 'issues', $closed + ['padding' => str_repeat('x', 2048)])->assertStatus(413);
    }

    public function test_closing_and_reopening_the_issue_moves_the_request_and_tells_followers(): void
    {
        $connection = $this->connect();
        $this->link($connection);
        $fan = User::factory()->create();
        Subscriptions::follow($fan, $this->board, $this->post);

        $delivery = (string) Str::uuid();
        $this->hook($connection, 'issues', ['action' => 'closed', 'issue' => ['number' => 42, 'state' => 'closed', 'state_reason' => 'completed', 'title' => 'Dark mode']], delivery: $delivery)
            ->assertOk()->assertJson(['result' => 'status_shipped']);
        $this->assertSame(PostStatus::Shipped, $this->post->fresh()->status);
        $event = StatusEvent::query()->where('post_id', $this->post->id)->where('kind', 'status')->latest('id')->firstOrFail();
        $this->assertNull($event->actor_id);
        $this->assertSame('closed', GitHubLink::query()->value('issue_state'));

        // GitHub redelivers: handled once.
        $this->hook($connection, 'issues', ['action' => 'closed', 'issue' => ['number' => 42, 'state' => 'closed', 'state_reason' => 'completed']], delivery: $delivery)
            ->assertOk()->assertJson(['result' => 'already_handled']);

        $this->hook($connection, 'issues', ['action' => 'reopened', 'issue' => ['number' => 42, 'state' => 'open']])->assertJson(['result' => 'status_open']);
        $this->assertSame(PostStatus::Open, $this->post->fresh()->status);
        $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertSee('Reopened on GitHub.');

        $this->hook($connection, 'issues', ['action' => 'closed', 'issue' => ['number' => 42, 'state' => 'closed', 'state_reason' => 'not_planned']])->assertJson(['result' => 'status_declined']);
        $this->assertSame(PostStatus::Declined, $this->post->fresh()->status);

        // Changes that came from GitHub are not sent back to it.
        $this->assertSame(0, GitHubOutboxItem::query()->count());
        Http::assertNothingSent();

        $this->artisan('deliveries:retry');
        Mail::assertSent(SubscriptionUpdateMail::class, 3);
        $this->assertDatabaseHas('github_events', ['delivery_id' => $delivery, 'result' => 'status_shipped']);
    }

    public function test_events_for_other_repositories_unlinked_issues_or_pending_requests_change_nothing(): void
    {
        $connection = $this->connect();
        $closed = ['action' => 'closed', 'issue' => ['number' => 42, 'state' => 'closed', 'state_reason' => 'completed']];

        $this->hook($connection, 'issues', $closed)->assertJson(['result' => 'ignored_unlinked']);
        $this->link($connection);
        $this->hook($connection, 'issues', array_merge($closed, ['repository' => ['full_name' => 'evil/app']]))->assertJson(['result' => 'ignored_repository']);
        $this->hook($connection, 'ping', ['zen' => 'Keep it simple'])->assertJson(['result' => 'pong']);

        $this->post->forceFill(['moderation' => Moderation::Pending])->save();
        $this->hook($connection, 'issues', $closed)->assertJson(['result' => 'ignored_post_not_published']);

        $connection->update(['sync_status' => false]);
        $this->post->forceFill(['moderation' => Moderation::Approved])->save();
        $this->hook($connection, 'issues', $closed)->assertJson(['result' => 'ignored_status_off']);
        $this->assertSame(PostStatus::Open, $this->post->fresh()->status);
    }

    public function test_issue_comments_wait_in_the_review_queue(): void
    {
        $connection = $this->connect();
        $this->link($connection);
        $comment = fn (int $id, string $body, string $type = 'User') => ['action' => 'created', 'issue' => ['number' => 42], 'comment' => ['id' => $id, 'body' => $body, 'user' => ['login' => 'octo-cat', 'type' => $type]]];

        $this->hook($connection, 'issue_comment', $comment(9001, 'Fixed in main.'))->assertJson(['result' => 'comment_queued']);
        $this->hook($connection, 'issue_comment', $comment(9001, 'Fixed in main.'))->assertJson(['result' => 'duplicate']);
        $this->hook($connection, 'issue_comment', $comment(9002, 'beep', 'Bot'))->assertJson(['result' => 'ignored_comment']);
        $this->hook($connection, 'issue_comment', $comment(9003, "copied\n<!-- feedboard:comment:1 -->"))->assertJson(['result' => 'own_comment']);

        $stored = Comment::query()->sole();
        $this->assertSame(Moderation::Pending, $stored->moderation);
        $this->assertSame('github', $stored->source);
        $this->assertSame('@octo-cat on GitHub', $stored->authorName());
        $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertDontSee('Fixed in main.');
        $this->actingAs($this->manager)->get(route('manage.moderation', $this->board->workspace->slug))->assertSee('@octo-cat on GitHub');

        // Approving it publishes it here and does not copy it back to GitHub.
        $this->actingAs($this->manager)->patch(route('manage.comments.update', [$this->board->workspace->slug, $stored->id]), ['moderation' => 'approved'])->assertStatus(303);
        auth()->logout();
        $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertSee('Fixed in main.')->assertSee('@octo-cat on GitHub');
        $this->assertSame(0, GitHubOutboxItem::query()->count());

        $connection->update(['sync_comments' => false]);
        $this->hook($connection, 'issue_comment', $comment(9004, 'More'))->assertJson(['result' => 'ignored_comments_off']);
    }

    public function test_feedboard_changes_close_reopen_and_comment_on_the_issue(): void
    {
        $connection = $this->connect();
        $link = $this->link($connection);
        Http::fake([
            self::API.'/repos/acme/app/issues/42' => Http::sequence()
                ->push(['number' => 42, 'state' => 'closed'])
                ->push(['number' => 42, 'state' => 'open']),
            self::API.'/repos/acme/app/issues/42/comments' => Http::response(['id' => 777], 201),
        ]);
        $patch = fn (array $data) => $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $this->post->id]), $data)->assertStatus(303);

        $patch(['action' => 'status', 'status' => 'planned']);
        Http::assertNothingSent();

        $patch(['action' => 'status', 'status' => 'shipped']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['state'] === 'closed' && $r['state_reason'] === 'completed');
        $this->assertSame('closed', $link->fresh()->issue_state);

        $patch(['action' => 'status', 'status' => 'open', 'explanation' => 'Regressed.']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['state'] === 'open');

        // A team reply goes to the issue with mentions defused and FeedBoard's marker.
        $this->actingAs($this->manager)->post(route('comments.store', $this->post->id), ['body' => 'Thanks @octocat, see #12'])->assertStatus(303);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/issues/42/comments')
            && str_contains($r['body'], "@\u{200B}octocat") && ! str_contains($r['body'], ' @octocat')
            && str_contains($r['body'], '<!-- feedboard:comment:'));
        $comment = Comment::query()->sole();
        $this->assertSame(777, $comment->github_comment_id);

        // GitHub's webhook for that comment is recognised and not imported again.
        $this->hook($connection, 'issue_comment', ['action' => 'created', 'issue' => ['number' => 42], 'comment' => ['id' => 777, 'body' => 'x '.'<!-- feedboard:comment:'.$comment->id.' -->', 'user' => ['login' => 'acme-bot', 'type' => 'User']]])
            ->assertJson(['result' => 'own_comment']);
        $this->assertSame(1, Comment::query()->count());
        $this->assertSame(3, GitHubOutboxItem::query()->where('state', GitHubOutboxItem::DONE)->count());
    }

    public function test_a_github_outage_never_blocks_the_change_and_is_retried(): void
    {
        $connection = $this->connect();
        $this->link($connection);
        Http::fake([self::API.'/*' => Http::sequence()->push(['message' => 'boom'], 502)->push(['number' => 42, 'state' => 'closed'])]);

        $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $this->post->id]), ['action' => 'status', 'status' => 'shipped'])->assertStatus(303);
        $this->assertSame(PostStatus::Shipped, $this->post->fresh()->status);
        $item = GitHubOutboxItem::query()->sole();
        $this->assertSame(GitHubOutboxItem::PENDING, $item->state);
        $this->assertNotNull($connection->fresh()->last_error);
        $this->actingAs($this->manager)->get(route('manage.boards.edit', [$this->board->workspace->slug, $this->board->id]))->assertSee('Last problem');

        $this->artisan('github:sync')->assertSuccessful();
        $this->assertSame(GitHubOutboxItem::PENDING, $item->fresh()->state, 'Not due yet.');
        $this->travel(2)->minutes();
        $this->artisan('github:sync')->assertSuccessful();
        $this->assertSame(GitHubOutboxItem::DONE, $item->fresh()->state);
        $this->assertNull($connection->fresh()->last_error);
    }

    public function test_an_issue_github_cannot_find_is_given_up_at_once(): void
    {
        $connection = $this->connect();
        $this->link($connection);
        Http::fake([self::API.'/*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $this->post->id]), ['action' => 'status', 'status' => 'shipped'])->assertStatus(303);
        $this->assertSame(GitHubOutboxItem::FAILED, GitHubOutboxItem::query()->value('state'));
    }

    public function test_linking_an_issue_and_opening_one_from_a_request(): void
    {
        // Issue links are rebuilt on github.com when GitHub returns anything unexpected.
        $api = 'https://api.github.com';
        config(['feedboard.github.api_url' => $api]);
        $connection = $this->connect();
        Http::fake([
            $api.'/repos/acme/app/issues/7' => Http::response(['number' => 7, 'title' => 'A pull request', 'pull_request' => ['url' => 'x']]),
            $api.'/repos/acme/app/issues/42' => Http::response(['number' => 42, 'title' => 'Dark mode', 'state' => 'open', 'html_url' => 'https://github.com/acme/app/issues/42']),
            $api.'/repos/acme/app/issues' => Http::response(['number' => 43, 'title' => 'CSV', 'state' => 'open', 'html_url' => 'javascript:alert(1)'], 201),
        ]);
        $url = route('manage.github.link', [$this->board->workspace->slug, $this->post->id]);

        $this->actingAs($this->manager)->post($url, ['action' => 'link', 'issue' => 7])->assertSessionHasErrors(['issue' => '#7 is a pull request. Link an issue.']);
        $this->actingAs($this->manager)->post($url, ['action' => 'link', 'issue' => 42])->assertStatus(303);
        $this->assertSame(42, $this->post->githubLink()->value('issue_number'));
        $this->actingAs($this->manager)->get(route('manage.posts.show', [$this->board->workspace->slug, $this->post->id]))->assertSee('acme/app#42');

        // The same issue cannot be linked twice on the board.
        $other = Post::factory()->approved()->create(['board_id' => $this->board->id, 'title' => 'CSV export', 'body' => 'Ping @everyone']);
        $otherUrl = route('manage.github.link', [$this->board->workspace->slug, $other->id]);
        $this->actingAs($this->manager)->post($otherUrl, ['action' => 'link', 'issue' => 42])->assertSessionHasErrors(['issue' => 'Issue #42 is already linked to request #'.$this->post->id.'.']);

        // Opening a new issue copies the request, with mentions defused, and keeps a safe link.
        $this->actingAs($this->manager)->post($otherUrl, ['action' => 'create'])->assertStatus(303);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/repos/acme/app/issues')
            && $r['title'] === 'CSV export' && str_contains($r['body'], "@\u{200B}everyone") && str_contains($r['body'], route('posts.show', [$this->board->slug, $other->id])));
        $this->assertSame('https://github.com/acme/app/issues/43', $other->githubLink()->value('issue_url'));

        $this->actingAs($this->manager)->delete(route('manage.github.unlink', [$this->board->workspace->slug, $other->id]))->assertStatus(303);
        $this->assertNull($other->githubLink()->first());
    }

    public function test_a_private_board_never_copies_to_a_public_repository(): void
    {
        $this->board->update(['visibility' => Board::PRIVATE]);
        $connection = $this->connect(['repository_private' => false]);

        $this->actingAs($this->manager)->post(route('manage.github.link', [$this->board->workspace->slug, $this->post->id]), ['action' => 'create'])
            ->assertSessionHasErrors('issue');
        Http::assertNothingSent();

        $this->link($connection);
        $this->actingAs($this->manager)->post(route('comments.store', $this->post->id), ['body' => 'Internal detail'])->assertStatus(303);
        $this->assertSame(0, GitHubOutboxItem::query()->count());

        // With a private repository, replies are copied.
        Http::fake([self::API.'/*' => Http::response(['id' => 5], 201)]);
        $connection->update(['repository_private' => true]);
        $this->actingAs($this->manager)->post(route('comments.store', $this->post->id), ['body' => 'Second detail'])->assertStatus(303);
        $this->assertSame(1, GitHubOutboxItem::query()->count());
    }

    public function test_deleting_the_issue_unlinks_the_request_and_disconnecting_removes_everything(): void
    {
        $connection = $this->connect();
        $this->link($connection);

        $this->hook($connection, 'issues', ['action' => 'deleted', 'issue' => ['number' => 42]])->assertJson(['result' => 'unlinked']);
        $this->assertSame(0, GitHubLink::query()->count());

        $this->link($connection);
        $this->actingAs($this->manager)->delete(route('manage.github.destroy', [$this->board->workspace->slug, $this->board->id]))->assertStatus(303);
        $this->assertDatabaseCount('github_connections', 0);
        $this->assertDatabaseCount('github_links', 0);
        $this->postJson(route('github.webhook', $connection->webhook_key), [])->assertNotFound();
    }

    public function test_a_new_webhook_secret_replaces_the_old_one(): void
    {
        $connection = $this->connect();
        $response = $this->actingAs($this->manager)->post(route('manage.github.secret', [$this->board->workspace->slug, $this->board->id]))->assertStatus(303);
        $secret = $response->getSession()->get('github_secret');

        $this->hook($connection->fresh(), 'ping', [], 'webhook-secret')->assertStatus(401);
        $this->hook($connection->fresh(), 'ping', [], $secret)->assertOk();
    }
}
