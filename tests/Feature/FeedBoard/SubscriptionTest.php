<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Enums\Role;
use App\Mail\SubscriptionConfirmMail;
use App\Mail\SubscriptionUpdateMail;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Delivery;
use App\Models\Post;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Subscriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** 0.2.0: follow a request or a board by email, with double opt-in and one-click unsubscribe. */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Post $post;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->board = Board::factory()->create(['title' => 'Ideas']);
        $this->post = Post::factory()->approved()->create(['board_id' => $this->board->id, 'title' => 'Dark mode']);
        $this->manager = $this->memberOf($this->board->workspace, Role::Manager);
    }

    private function guestFollows(string $email, ?Post $post = null): string
    {
        $this->post(route('subscriptions.store', $this->board->slug), array_filter(['email' => $email, 'post' => $post?->id]))
            ->assertStatus(303)->assertSessionHas('status');

        $token = null;
        Mail::assertSent(SubscriptionConfirmMail::class, function (SubscriptionConfirmMail $mail) use ($email, &$token) {
            if ($mail->subscription->email === $email) {
                $token = basename($mail->content()->with['url']);
            }

            return true;
        });

        return (string) $token;
    }

    private function confirmed(string $email, ?Post $post = null): Subscription
    {
        $token = $this->guestFollows($email, $post);
        $this->post(route('subscriptions.confirm', $token))->assertOk();

        return Subscription::query()->where('email', $email)->firstOrFail();
    }

    private function changeStatus(PostStatus $to, ?string $explanation = null): void
    {
        $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $this->post->id]), array_filter([
            'action' => 'status', 'status' => $to->value, 'explanation' => $explanation,
        ]))->assertStatus(303);
        auth()->logout();
    }

    /** @return list<string> recipients of update emails sent so far */
    private function sendDue(): array
    {
        $this->artisan('deliveries:retry')->assertSuccessful();
        $to = [];
        Mail::assertSent(SubscriptionUpdateMail::class, function (SubscriptionUpdateMail $mail) use (&$to) {
            $to[] = $mail->to[0]['address'];

            return true;
        });

        return $to;
    }

    public function test_a_visitor_confirms_by_button_not_by_opening_the_link(): void
    {
        $token = $this->guestFollows('fan@example.com', $this->post);
        $subscription = Subscription::query()->firstOrFail();
        $this->assertNull($subscription->confirmed_at);
        $this->assertSame('post:'.$this->post->id, $subscription->target);
        // The token is stored hashed and encrypted, never as is.
        $this->assertDatabaseMissing('subscriptions', ['token_hash' => $token]);
        $this->assertNotSame($token, $subscription->getRawOriginal('token_encrypted'));

        // Mail scanners open links: GET shows a button and confirms nothing.
        $this->get(route('subscriptions.confirm.show', $token))->assertOk()->assertSee('Yes, send me updates')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertNull($subscription->fresh()->confirmed_at);

        $this->post(route('subscriptions.confirm', $token))->assertOk()->assertSee('Updates confirmed');
        $this->assertNotNull($subscription->fresh()->confirmed_at);

        $this->get(route('subscriptions.confirm.show', 'not-a-real-token-'.str_repeat('a', 40)))->assertNotFound();
    }

    public function test_the_form_answers_the_same_and_does_not_flood_an_address(): void
    {
        $first = $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'fan@example.com'])->assertStatus(303);
        $again = $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'FAN@example.com'])->assertStatus(303);
        $this->assertSame($first->getSession()->get('status'), $again->getSession()->get('status'));
        Mail::assertSent(SubscriptionConfirmMail::class, 1);

        // After the resend window a new link goes out, and only the newest one works.
        $old = Subscription::query()->firstOrFail()->token();
        $this->travel(Subscriptions::RESEND_AFTER_MINUTES + 1)->minutes();
        $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'fan@example.com']);
        Mail::assertSent(SubscriptionConfirmMail::class, 2);
        $this->post(route('subscriptions.confirm', $old))->assertNotFound();

        // A confirmed address gets nothing more from the form, and sees the same message.
        $this->post(route('subscriptions.confirm', Subscription::query()->firstOrFail()->token()))->assertOk();
        $this->travel(Subscriptions::RESEND_AFTER_MINUTES + 1)->minutes();
        $last = $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'fan@example.com']);
        $this->assertSame($first->getSession()->get('status'), $last->getSession()->get('status'));
        Mail::assertSent(SubscriptionConfirmMail::class, 2);

        $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'nope'])->assertSessionHasErrors('email');
        $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'x@example.com', 'post' => 999999])->assertNotFound();
    }

    public function test_followers_hear_about_status_changes_once_with_unsubscribe_headers(): void
    {
        $this->confirmed('post-fan@example.com', $this->post);
        $this->confirmed('board-fan@example.com');
        $both = $this->confirmed('both@example.com', $this->post);
        $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'both@example.com']);
        $this->post(route('subscriptions.confirm', Subscription::query()->where('target', 'board:'.$this->board->id)->where('email', 'both@example.com')->firstOrFail()->token()))->assertOk();
        $this->guestFollows('never-confirmed@example.com', $this->post);
        Subscriptions::follow($this->manager, $this->board, $this->post);

        $this->changeStatus(PostStatus::Planned, 'Next month.');

        // Written in the same transaction, sent by the scheduler.
        $this->assertSame(3, Delivery::query()->where('kind', 'subscription')->count());
        $to = $this->sendDue();
        sort($to);
        $this->assertSame(['board-fan@example.com', 'both@example.com', 'post-fan@example.com'], $to);

        Mail::assertSent(SubscriptionUpdateMail::class, function (SubscriptionUpdateMail $mail) {
            $headers = $mail->headers()->text;
            $content = $mail->content()->with;

            return $mail->kind === 'status'
                && $mail->envelope()->subject === '[Ideas] Dark mode: now Planned'
                && $content['explanation'] === 'Next month.'
                && str_starts_with($headers['List-Unsubscribe'], '<'.url('/unsubscribe/'))
                && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
        $this->assertSame($both->email, 'both@example.com');
    }

    public function test_small_batches_go_out_without_cron_and_big_ones_wait_for_it(): void
    {
        $this->confirmed('one@example.com', $this->post);
        $this->confirmed('two@example.com', $this->post);

        $this->changeStatus(PostStatus::Planned);
        // No deliveries:retry here: sent right after the response.
        Mail::assertSent(SubscriptionUpdateMail::class, 2);
        $this->assertSame(2, Delivery::query()->where('kind', 'subscription')->where('state', Delivery::SENT)->count());

        config(['feedboard.subscriptions.send_inline_up_to' => 1]);
        $this->changeStatus(PostStatus::InProgress);
        Mail::assertSent(SubscriptionUpdateMail::class, 2);
        $this->artisan('deliveries:retry');
        Mail::assertSent(SubscriptionUpdateMail::class, 4);
    }

    public function test_published_replies_reach_request_followers_but_not_their_author(): void
    {
        $this->confirmed('fan@example.com', $this->post);
        $commenter = User::factory()->create();
        Subscriptions::follow($commenter, $this->board, $this->post);

        $this->actingAs($commenter)->post(route('comments.store', $this->post->id), ['body' => 'Please add this'])->assertStatus(303);
        $this->assertSame(0, Delivery::query()->where('kind', 'subscription')->count(), 'Pending comments notify nobody.');

        $comment = Comment::query()->firstOrFail();
        $patch = fn (array $data) => $this->actingAs($this->manager)->patch(route('manage.comments.update', [$this->board->workspace->slug, $comment->id]), $data);
        $patch(['moderation' => 'approved'])->assertStatus(303);
        $this->assertSame(['fan@example.com'], $this->sendDue());

        // Hide and restore: the reply is announced only once.
        $patch(['moderation' => 'hidden', 'reason' => 'Oops'])->assertStatus(303);
        $patch(['moderation' => 'approved'])->assertStatus(303);
        $this->artisan('deliveries:retry');
        Mail::assertSent(SubscriptionUpdateMail::class, 1);

        // A team reply is published at once and announced.
        $this->actingAs($this->manager)->post(route('comments.store', $this->post->id), ['body' => 'On it'])->assertStatus(303);
        $this->artisan('deliveries:retry');
        Mail::assertSent(SubscriptionUpdateMail::class, fn ($m) => $m->kind === 'comment' && str_contains($m->content()->with['commentAuthor'], '(team)'));
        Mail::assertNotSent(SubscriptionUpdateMail::class, fn ($m) => $m->to[0]['address'] === $commenter->email && $m->detail?->body === 'Please add this');
    }

    public function test_board_followers_hear_about_new_requests_and_the_author_follows_their_own(): void
    {
        $this->confirmed('board-fan@example.com');
        $author = User::factory()->create();

        $this->actingAs($author)->post(route('posts.store', $this->board->slug), ['title' => 'CSV export', 'body' => 'Please', 'follow' => '1'])->assertStatus(303);
        $post = Post::query()->where('title', 'CSV export')->firstOrFail();
        $this->assertTrue(Subscription::query()->where('target', 'post:'.$post->id)->where('email', $author->email)->firstOrFail()->isActive());
        $this->assertSame(0, Delivery::query()->where('kind', 'subscription')->count(), 'Pending requests notify nobody.');

        $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $post->id]), ['action' => 'moderate', 'moderation' => 'approved'])->assertStatus(303);
        $this->assertSame(['board-fan@example.com'], $this->sendDue());
        Mail::assertSent(SubscriptionUpdateMail::class, fn ($m) => $m->kind === 'post' && $m->envelope()->subject === '[Ideas] New request: CSV export');

        // Unticking the box means no subscription.
        $this->actingAs($author)->post(route('posts.store', $this->board->slug), ['title' => 'PDF export', 'body' => 'Please', 'follow' => '0']);
        $this->assertSame(1, Subscription::query()->where('email', $author->email)->count());
    }

    public function test_one_click_unsubscribe_works_from_the_page_and_from_mail_apps(): void
    {
        $subscription = $this->confirmed('fan@example.com', $this->post);
        $token = $subscription->token();

        $this->get(route('unsubscribe.show', $token))->assertOk()->assertSee('Unsubscribe');
        $this->assertTrue($subscription->fresh()->isActive(), 'Opening the link changes nothing.');

        // RFC 8058: the mail app POSTs List-Unsubscribe=One-Click without a session or CSRF token.
        $this->call('POST', route('unsubscribe.store', $token), ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('Unsubscribed.');
        $this->assertFalse($subscription->fresh()->isActive());

        $this->changeStatus(PostStatus::Planned);
        $this->assertSame(0, Delivery::query()->where('kind', 'subscription')->count());
        $this->post(route('unsubscribe.store', $token))->assertOk()->assertSee('no longer gets updates');
    }

    public function test_an_unsubscribe_after_the_email_was_queued_still_stops_it(): void
    {
        config(['feedboard.subscriptions.send_inline_up_to' => 0]);
        $subscription = $this->confirmed('fan@example.com', $this->post);
        $this->changeStatus(PostStatus::Planned);
        $this->post(route('unsubscribe.store', $subscription->token()))->assertOk();

        $this->artisan('deliveries:retry');
        Mail::assertNotSent(SubscriptionUpdateMail::class);
        $this->assertSame(Delivery::CANCELLED, Delivery::query()->where('kind', 'subscription')->value('state'));
    }

    public function test_unsubscribe_everywhere_stops_every_subscription_of_the_address(): void
    {
        $one = $this->confirmed('fan@example.com', $this->post);
        $this->confirmed('fan@example.com');
        $this->confirmed('other@example.com');

        $this->post(route('unsubscribe.everywhere', $one->token()))->assertOk()->assertSee('no more update emails');
        $this->assertSame(0, Subscription::query()->active()->where('email', 'fan@example.com')->count());
        $this->assertSame(1, Subscription::query()->active()->count());
    }

    public function test_signed_in_accounts_follow_at_once_and_can_stop(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('subscriptions.store', $this->board->slug), ['post' => $this->post->id])->assertStatus(303);
        Mail::assertNotSent(SubscriptionConfirmMail::class);
        $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertSee('Stop following');

        $this->delete(route('subscriptions.destroy', $this->board->slug), ['post' => $this->post->id])->assertStatus(303);
        $this->assertFalse(Subscription::query()->firstOrFail()->isActive());
        $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertSee('Follow this request');

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->post(route('subscriptions.store', $this->board->slug), [])->assertStatus(303);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_followers_of_a_private_board_who_lose_access_get_nothing(): void
    {
        $board = Board::factory()->private()->create(['title' => 'Partners']);
        $post = Post::factory()->approved()->create(['board_id' => $board->id, 'title' => 'Secret']);
        $manager = $this->memberOf($board->workspace, Role::Manager);
        $partner = User::factory()->create(['email' => 'partner@example.com']);
        $member = $this->memberOf($board->workspace, Role::Member);
        $viewer = $board->viewers()->create(['email' => 'partner@example.com']);

        // Visitors cannot even reach the form.
        $this->post(route('subscriptions.store', $board->slug), ['email' => 'x@example.com'])->assertNotFound();

        $this->actingAs($partner)->post(route('subscriptions.store', $board->slug), ['post' => $post->id])->assertStatus(303);
        $this->actingAs($member)->post(route('subscriptions.store', $board->slug), ['post' => $post->id])->assertStatus(303);
        $viewer->delete();

        $this->actingAs($manager)->patch(route('manage.posts.update', [$board->workspace->slug, $post->id]), ['action' => 'status', 'status' => 'planned'])->assertStatus(303);
        $this->artisan('deliveries:retry');

        Mail::assertSent(SubscriptionUpdateMail::class, 1);
        Mail::assertSent(SubscriptionUpdateMail::class, fn ($m) => $m->to[0]['address'] === $member->email);
        $this->assertDatabaseHas('deliveries', ['recipient' => 'partner@example.com', 'state' => Delivery::CANCELLED]);
    }

    public function test_a_request_hidden_before_the_email_goes_out_is_not_mentioned(): void
    {
        config(['feedboard.subscriptions.send_inline_up_to' => 0]);
        $this->confirmed('fan@example.com', $this->post);
        $this->changeStatus(PostStatus::Planned);
        $this->actingAs($this->manager)->patch(route('manage.posts.update', [$this->board->workspace->slug, $this->post->id]), ['action' => 'moderate', 'moderation' => 'hidden', 'reason' => 'Spam'])->assertStatus(303);

        $this->artisan('deliveries:retry');
        Mail::assertNotSent(SubscriptionUpdateMail::class);
    }

    public function test_unconfirmed_requests_are_deleted_after_a_week(): void
    {
        $this->guestFollows('fan@example.com');
        $this->confirmed('kept@example.com');
        $this->travel(Subscriptions::PENDING_DAYS + 1)->days();

        $this->artisan('feedboard:prune')->assertSuccessful();
        $this->assertSame(['kept@example.com'], Subscription::query()->pluck('email')->all());
    }

    public function test_hidden_requests_cannot_be_followed(): void
    {
        $hidden = Post::factory()->hidden()->create(['board_id' => $this->board->id]);
        $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'fan@example.com', 'post' => $hidden->id])->assertNotFound();
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(Moderation::Hidden, $hidden->moderation);
    }
}
