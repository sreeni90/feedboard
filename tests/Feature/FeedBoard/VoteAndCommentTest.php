<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A04-03: comments and votes; toggling a vote is safe under retries. */
class VoteAndCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_vote_is_idempotent_under_retries_and_removal_too(): void
    {
        $post = Post::factory()->approved()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        $this->putJson(route('votes.update', $post->id))->assertOk()->assertJson(['votes' => 1, 'voted' => true]);
        $this->putJson(route('votes.update', $post->id))->assertOk()->assertJson(['votes' => 1]);
        $this->put(route('votes.update', $post->id))->assertStatus(303);
        $this->assertSame(1, Vote::query()->where('post_id', $post->id)->count());

        $this->actingAs(User::factory()->create())->putJson(route('votes.update', $post->id))->assertJson(['votes' => 2]);

        $this->actingAs($voter)->deleteJson(route('votes.destroy', $post->id))->assertJson(['votes' => 1, 'voted' => false]);
        $this->deleteJson(route('votes.destroy', $post->id))->assertJson(['votes' => 1]);

        $this->get(route('posts.show', [$post->board->slug, $post->id]))->assertSee('1 vote');
    }

    public function test_only_verified_accounts_vote_and_only_on_public_requests(): void
    {
        $post = Post::factory()->approved()->create();
        $pending = Post::factory()->create();
        $hidden = Post::factory()->hidden()->create();

        $this->put(route('votes.update', $post->id))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->put(route('votes.update', $post->id))->assertRedirect(route('verification.notice'));

        $this->actingAs(User::factory()->create());
        $this->put(route('votes.update', $pending->id))->assertNotFound();
        $this->put(route('votes.update', $hidden->id))->assertNotFound();
        $this->get('/posts/'.$post->id.'/vote')->assertStatus(405);

        $this->assertSame(0, Vote::query()->count());
    }

    public function test_comments_are_queued_for_moderation(): void
    {
        $post = Post::factory()->approved()->create();
        $this->actingAs(User::factory()->create(['name' => 'Commenter']));

        $this->post(route('comments.store', $post->id), ['body' => 'Same here, we need it.', 'moderation' => 'approved', 'by_team' => 1])->assertStatus(303);

        $comment = Comment::query()->sole();
        $this->assertSame('pending', $comment->moderation->value);
        $this->assertFalse($comment->by_team);
        $this->get(route('posts.show', [$post->board->slug, $post->id]))->assertDontSee('Same here, we need it.');
    }

    /** A04-T04: commenting on a hidden request returns 404 and stores nothing. */
    public function test_comment_on_a_hidden_or_pending_request_is_not_found(): void
    {
        $hidden = Post::factory()->hidden()->create();
        $pending = Post::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->post(route('comments.store', $hidden->id), ['body' => 'Hello?'])->assertNotFound();
        $this->post(route('comments.store', $pending->id), ['body' => 'Hello?'])->assertNotFound();
        $this->post(route('comments.store', 999999), ['body' => 'Hello?'])->assertNotFound();

        $this->assertSame(0, Comment::query()->count());
    }

    public function test_a_manager_reply_is_published_as_the_team(): void
    {
        $board = Board::factory()->create();
        $post = Post::factory()->approved()->create(['board_id' => $board->id]);
        $manager = $this->memberOf($board->workspace, Role::Manager, ['name' => 'Mina Maintainer']);
        $member = $this->memberOf($board->workspace, Role::Member);

        $this->actingAs($manager)->post(route('comments.store', $post->id), ['body' => 'We are looking at this.'])->assertStatus(303);
        $this->actingAs($member)->post(route('comments.store', $post->id), ['body' => 'Member opinion'])->assertStatus(303);

        $this->get(route('posts.show', [$board->slug, $post->id]))->assertSee('We are looking at this.')->assertSee('Team')->assertDontSee('Member opinion');
        // A manager of a different workspace is an ordinary account here.
        $stranger = $this->memberOf(Board::factory()->create()->workspace, Role::Manager);
        $this->actingAs($stranger)->post(route('comments.store', $post->id), ['body' => 'Stranger'])->assertStatus(303);
        $this->assertFalse(Comment::query()->where('body', 'Stranger')->sole()->by_team);
    }

    public function test_repeated_comment_with_the_same_key_is_stored_once(): void
    {
        $post = Post::factory()->approved()->create();
        $key = (string) Str::uuid();
        $this->actingAs(User::factory()->create());

        $this->post(route('comments.store', $post->id), ['body' => 'Once', 'submission_key' => $key])->assertStatus(303);
        $this->post(route('comments.store', $post->id), ['body' => 'Once', 'submission_key' => $key])->assertStatus(303);

        $this->assertSame(1, Comment::query()->count());
    }
}
