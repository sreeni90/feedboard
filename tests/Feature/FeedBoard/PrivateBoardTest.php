<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\PostStatus;
use App\Enums\Role;
use App\Mail\BoardAccessMail;
use App\Models\Board;
use App\Models\BoardViewer;
use App\Models\Changelog;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vote;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** 0.2.0: private boards are readable by workspace members and invited addresses only, on every route. */
class PrivateBoardTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->board = Board::factory()->private()->create(['title' => 'Partner roadmap']);
        $this->post = Post::factory()->approved()->status(PostStatus::Shipped)->create(['board_id' => $this->board->id, 'title' => 'Secret launch plan']);
        $changelog = Changelog::query()->create(['board_id' => $this->board->id, 'slug' => 'spring', 'title' => 'Spring release', 'body' => 'Notes', 'published_on' => now()->toDateString(), 'published_at' => now()]);
        $changelog->posts()->attach($this->post->id);
    }

    /** @return array<string, array{0: string, 1: string}> every public route of a board */
    private function routes(): array
    {
        return [
            'board' => ['get', route('boards.show', $this->board->slug)],
            'search' => ['get', route('boards.show', [$this->board->slug, 'q' => 'Secret'])],
            'roadmap' => ['get', route('boards.roadmap', $this->board->slug)],
            'changelog' => ['get', route('boards.changelog', $this->board->slug)],
            'release' => ['get', route('boards.release', [$this->board->slug, 'spring'])],
            'post' => ['get', route('posts.show', [$this->board->slug, $this->post->id])],
        ];
    }

    public function test_outsiders_get_not_found_everywhere_and_nothing_is_stored(): void
    {
        $outsider = User::factory()->create();

        foreach ([null, $outsider] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach ($this->routes() as $name => [$method, $url]) {
                $this->{$method}($url)->assertNotFound()->assertDontSee('Secret launch plan');
            }
            $this->get(route('home'))->assertOk()->assertDontSee('Partner roadmap');
            $this->post(route('subscriptions.store', $this->board->slug), ['email' => 'x@example.com', 'post' => $this->post->id])->assertNotFound();
        }

        // Writes by a signed-in outsider: post, vote (form and JSON), comment, follow.
        $this->post(route('posts.store', $this->board->slug), ['title' => 'Let me in', 'body' => 'Please'])->assertNotFound();
        $this->put(route('votes.update', $this->post->id))->assertNotFound();
        $this->putJson(route('votes.update', $this->post->id))->assertNotFound()->assertJsonMissing(['votes' => 0]);
        $this->delete(route('votes.destroy', $this->post->id))->assertNotFound();
        $this->post(route('comments.store', $this->post->id), ['body' => 'Hello'])->assertNotFound();
        $this->delete(route('subscriptions.destroy', $this->board->slug))->assertNotFound();

        $this->assertSame(1, Post::query()->count());
        $this->assertSame(0, Vote::query()->count());
        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_workspace_members_and_invited_verified_addresses_can_read_and_take_part(): void
    {
        $member = $this->memberOf($this->board->workspace, Role::Member);
        $guest = User::factory()->create(['email' => 'partner@example.com']);
        $unverified = User::factory()->unverified()->create(['email' => 'late@example.com']);
        $this->board->viewers()->create(['email' => 'Partner@Example.com']);
        $this->board->viewers()->create(['email' => 'late@example.com']);

        foreach ([$member, $guest] as $user) {
            $this->actingAs($user);
            foreach ($this->routes() as [$method, $url]) {
                $this->{$method}($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertSee('Secret launch plan')->assertSee('Private board');
            $this->get(route('home'))->assertSee('Partner roadmap')->assertSee('Private');
        }

        $this->actingAs($guest)->putJson(route('votes.update', $this->post->id))->assertOk()->assertJson(['votes' => 1]);
        $this->actingAs($guest)->post(route('comments.store', $this->post->id), ['body' => 'Looks good'])->assertStatus(303);
        $this->assertSame(1, Comment::query()->count());

        // An address that is not verified yet proves nothing.
        $this->actingAs($unverified)->get(route('boards.show', $this->board->slug))->assertNotFound();
    }

    public function test_removing_a_person_or_changing_their_address_ends_access_on_the_next_request(): void
    {
        $guest = User::factory()->create(['email' => 'partner@example.com']);
        $viewer = $this->board->viewers()->create(['email' => 'partner@example.com']);
        $manager = $this->memberOf($this->board->workspace, Role::Manager);

        $this->actingAs($guest)->get(route('boards.show', $this->board->slug))->assertOk();

        $this->actingAs($manager)->delete(route('manage.viewers.destroy', [$this->board->workspace->slug, $this->board->id, $viewer->id]))->assertStatus(303);
        $this->actingAs($guest)->get(route('posts.show', [$this->board->slug, $this->post->id]))->assertNotFound();
        $this->assertDatabaseHas('activity_logs', ['event' => 'board.viewer_removed', 'actor_id' => $manager->id]);

        // Back on the list, then the account switches to another address.
        $this->board->viewers()->create(['email' => 'partner@example.com']);
        $this->actingAs($guest)->get(route('boards.show', $this->board->slug))->assertOk();
        $guest->forceFill(['email' => 'someone-else@example.com'])->save();
        $this->actingAs($guest->fresh())->get(route('boards.show', $this->board->slug))->assertNotFound();
    }

    public function test_a_revoked_member_loses_access(): void
    {
        $member = $this->memberOf($this->board->workspace, Role::Member);
        $this->actingAs($member)->get(route('boards.roadmap', $this->board->slug))->assertOk()->assertSee('Secret launch plan');

        $member->memberships()->update(['revoked_at' => now()]);
        $this->actingAs($member)->get(route('boards.roadmap', $this->board->slug))->assertNotFound();
    }

    public function test_public_boards_stay_open_and_cacheable_by_nobody_new(): void
    {
        $public = Board::factory()->create(['title' => 'Open ideas']);
        Post::factory()->approved()->create(['board_id' => $public->id, 'title' => 'Dark mode']);

        $this->get(route('boards.show', $public->slug))->assertOk()->assertSee('Dark mode')->assertHeaderMissing('X-Robots-Tag');
        $this->get(route('home'))->assertSee('Open ideas')->assertDontSee('Partner roadmap');
    }

    public function test_manager_makes_a_board_private_and_back(): void
    {
        $board = Board::factory()->create(['title' => 'Customer ideas']);
        $manager = $this->memberOf($board->workspace, Role::Manager);
        $url = route('manage.boards.update', [$board->workspace->slug, $board->id]);

        $this->actingAs($manager)->put($url, ['title' => 'Customer ideas', 'enabled' => 1, 'visibility' => 'secret'])->assertSessionHasErrors('visibility');
        $this->actingAs($manager)->put($url, ['title' => 'Customer ideas', 'enabled' => 1, 'visibility' => 'private'])->assertStatus(303);
        $this->assertTrue($board->fresh()->isPrivate());
        $this->assertDatabaseHas('activity_logs', ['event' => 'board.visibility', 'actor_id' => $manager->id]);

        auth()->logout();
        $this->get(route('boards.show', $board->slug))->assertNotFound();

        $this->actingAs($manager)->get(route('manage.boards.edit', [$board->workspace->slug, $board->id]))->assertOk()->assertSee('People outside the workspace');
        $this->actingAs($manager)->put($url, ['title' => 'Customer ideas', 'enabled' => 1, 'visibility' => 'public'])->assertStatus(303);
        auth()->logout();
        $this->get(route('boards.show', $board->slug))->assertOk();
    }

    public function test_adding_people_emails_them_a_link_that_only_opens_registration_for_their_address(): void
    {
        Mail::fake();
        app(Settings::class)->set('registration_mode', 'invite');
        $manager = $this->memberOf($this->board->workspace, Role::Manager);
        $url = route('manage.viewers.store', [$this->board->workspace->slug, $this->board->id]);

        $this->actingAs($manager)->post($url, ['emails' => 'not-an-email'])->assertSessionHasErrors('email_list.0');
        $this->actingAs($manager)->post($url, ['emails' => ''])->assertSessionHasErrors('email_list');
        $this->actingAs($manager)->post($url, ['emails' => "new@example.com, Friend@Example.com\nfriend@example.com"])->assertStatus(303);
        $this->assertSame(['friend@example.com', 'new@example.com'], $this->board->viewers()->pluck('email')->all());
        // Adding the same people again sends nothing new.
        $this->actingAs($manager)->post($url, ['emails' => 'new@example.com'])->assertSessionHas('status', 'Those people already have access.');

        $link = null;
        Mail::assertSent(BoardAccessMail::class, 2);
        Mail::assertSent(BoardAccessMail::class, function (BoardAccessMail $mail) use (&$link) {
            if ($mail->viewer->email === 'new@example.com') {
                $link = $mail->content()->with['url'];
            }

            return true;
        });
        $this->assertNotNull($link);
        $this->assertStringNotContainsString((string) BoardViewer::query()->where('email', 'new@example.com')->value('token_hash'), $link);

        auth()->logout();
        // Without the link, invite-only registration stays shut.
        $this->get(route('register'))->assertNotFound();

        $this->get($link)->assertRedirect(route('register'));
        $this->get(route('register'))->assertOk()->assertSee('new@example.com');
        $this->post(route('register.store'), ['name' => 'Other', 'email' => 'other@example.com', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);

        $this->post(route('register.store'), ['name' => 'New', 'email' => 'new@example.com', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'])->assertStatus(303);
        $user = User::query()->where('email', 'new@example.com')->firstOrFail();
        // Registered but not verified yet: still no access.
        $this->actingAs($user)->get(route('boards.show', $this->board->slug))->assertNotFound();
        $user->markEmailAsVerified();
        $this->actingAs($user->fresh())->get(route('boards.show', $this->board->slug))->assertOk();

        $this->get(route('board-access.show', str_repeat('x', 48)))->assertNotFound();
    }

    public function test_access_link_for_a_signed_in_person_with_another_address_says_so(): void
    {
        Mail::fake();
        $manager = $this->memberOf($this->board->workspace, Role::Manager);
        $this->actingAs($manager)->post(route('manage.viewers.store', [$this->board->workspace->slug, $this->board->id]), ['emails' => 'friend@example.com']);
        $viewer = BoardViewer::query()->firstOrFail();

        $this->actingAs(User::factory()->create())->get(route('board-access.show', $viewer->token_encrypted))
            ->assertForbidden()->assertSee('friend@example.com');
    }

    public function test_people_added_to_a_public_board_get_no_email(): void
    {
        Mail::fake();
        $board = Board::factory()->create();
        $manager = $this->memberOf($board->workspace, Role::Manager);
        $this->actingAs($manager)->post(route('manage.viewers.store', [$board->workspace->slug, $board->id]), ['emails' => 'friend@example.com'])->assertStatus(303);

        Mail::assertNothingSent();
        $this->assertDatabaseHas('board_viewers', ['board_id' => $board->id, 'email' => 'friend@example.com']);
    }

    public function test_managers_of_another_workspace_cannot_change_the_list(): void
    {
        $other = $this->memberOf(Board::factory()->create()->workspace, Role::Manager);
        $viewer = $this->board->viewers()->create(['email' => 'partner@example.com']);

        $this->actingAs($other)->post(route('manage.viewers.store', [$this->board->workspace->slug, $this->board->id]), ['emails' => 'me@example.com'])->assertNotFound();
        $this->actingAs($other)->delete(route('manage.viewers.destroy', [$this->board->workspace->slug, $this->board->id, $viewer->id]))->assertNotFound();
        $member = $this->memberOf($this->board->workspace, Role::Member);
        $this->actingAs($member)->post(route('manage.viewers.store', [$this->board->workspace->slug, $this->board->id]), ['emails' => 'me@example.com'])->assertForbidden();
        $this->assertSame(1, BoardViewer::query()->count());
    }
}
