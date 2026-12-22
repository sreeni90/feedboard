<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Enums\Role;
use App\Models\Board;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A04-04: moderation; duplicate and status changes produce an audit trail. */
class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private function patchPost(User $user, Post $post, array $data)
    {
        return $this->actingAs($user)->patch(route('manage.posts.update', [$post->board->workspace->slug, $post->id]), $data);
    }

    public function test_approve_and_hide_are_recorded_with_actor_and_reason(): void
    {
        $post = Post::factory()->create(['title' => 'Dark mode']);
        $manager = $this->memberOf($post->board->workspace, Role::Manager);

        $this->patchPost($manager, $post, ['action' => 'moderate', 'moderation' => 'approved'])->assertStatus(303);
        $this->assertSame(Moderation::Approved, $post->fresh()->moderation);
        $this->assertNotNull($post->fresh()->approved_at);
        $this->get(route('boards.show', $post->board->slug))->assertSee('Dark mode');

        $this->patchPost($manager, $post, ['action' => 'moderate', 'moderation' => 'hidden'])->assertSessionHasErrors('reason');
        $this->patchPost($manager, $post, ['action' => 'moderate', 'moderation' => 'hidden', 'reason' => 'Off topic'])->assertStatus(303);
        $this->assertSame('Off topic', $post->fresh()->hidden_reason);
        $this->get(route('boards.show', $post->board->slug))->assertDontSee('Dark mode');

        $events = StatusEvent::query()->where('post_id', $post->id)->orderBy('id')->get();
        $this->assertSame([['moderation', 'pending', 'approved'], ['moderation', 'approved', 'hidden']], $events->map(fn ($e) => [$e->kind, $e->old_status, $e->new_status])->all());
        $this->assertSame($manager->id, $events->last()->actor_id);
        $this->assertSame('Off topic', $events->last()->explanation);
        $this->assertFalse($events->last()->public);
        $this->assertDatabaseHas('activity_logs', ['event' => 'post.hidden', 'actor_id' => $manager->id, 'subject_id' => $post->id]);
    }

    public function test_status_moves_forward_and_decline_or_reopen_need_a_public_explanation(): void
    {
        $post = Post::factory()->create(['title' => 'API keys']);
        $owner = $post->board->workspace->owner;

        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'planned'])->assertSessionHasErrors('status');
        $post->update(['moderation' => Moderation::Approved]);

        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'planned', 'explanation' => 'Next quarter.'])->assertStatus(303);
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'open'])->assertSessionHasErrors('status');
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'declined'])->assertSessionHasErrors('explanation');
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'declined', 'explanation' => 'Out of scope for now.'])->assertStatus(303);
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'shipped'])->assertSessionHasErrors('status');
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'open', 'explanation' => 'Customers asked again.'])->assertStatus(303);
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'shipped'])->assertStatus(303);
        $this->patchPost($owner, $post, ['action' => 'status', 'status' => 'declined', 'explanation' => 'x'])->assertSessionHasErrors('status');

        $this->assertSame(PostStatus::Shipped, $post->fresh()->status);
        $trail = StatusEvent::query()->where('post_id', $post->id)->where('kind', 'status')->orderBy('id')->get(['old_status', 'new_status', 'public'])->toArray();
        $this->assertSame([
            ['old_status' => 'open', 'new_status' => 'planned', 'public' => true],
            ['old_status' => 'planned', 'new_status' => 'declined', 'public' => true],
            ['old_status' => 'declined', 'new_status' => 'open', 'public' => true],
            ['old_status' => 'open', 'new_status' => 'shipped', 'public' => true],
        ], $trail);

        $this->get(route('posts.show', [$post->board->slug, $post->id]))->assertSee('Out of scope for now.')->assertSee('Customers asked again.');
    }

    /** A04-T03: two posts cannot be duplicates of each other. */
    public function test_duplicate_cycles_self_links_and_cross_board_links_are_rejected(): void
    {
        $board = Board::factory()->create();
        $owner = $board->workspace->owner;
        [$a, $b, $c] = Post::factory()->approved()->count(3)->create(['board_id' => $board->id]);
        $elsewhere = Post::factory()->approved()->create(['board_id' => Board::factory()->create(['workspace_id' => $board->workspace_id])->id]);

        $this->patchPost($owner, $a, ['action' => 'duplicate', 'duplicate_of' => $b->id])->assertStatus(303)->assertSessionHasNoErrors();
        $this->patchPost($owner, $b, ['action' => 'duplicate', 'duplicate_of' => $a->id])->assertSessionHasErrors('duplicate_of');
        $this->assertNull($b->fresh()->duplicate_of);

        // Longer cycles are caught too: b -> c, then c -> a would close a -> b -> c -> a.
        $this->patchPost($owner, $b, ['action' => 'duplicate', 'duplicate_of' => $c->id])->assertSessionHasNoErrors();
        $this->patchPost($owner, $c, ['action' => 'duplicate', 'duplicate_of' => $a->id])->assertSessionHasErrors('duplicate_of');
        $this->assertNull($c->fresh()->duplicate_of);

        $this->patchPost($owner, $c, ['action' => 'duplicate', 'duplicate_of' => $c->id])->assertSessionHasErrors('duplicate_of');
        $this->patchPost($owner, $c, ['action' => 'duplicate', 'duplicate_of' => $elsewhere->id])->assertSessionHasErrors('duplicate_of');
        $this->assertNull($c->fresh()->duplicate_of);

        $trail = StatusEvent::query()->where('kind', 'duplicate')->orderBy('id')->get(['post_id', 'new_status', 'actor_id'])->toArray();
        $this->assertSame([
            ['post_id' => $a->id, 'new_status' => '#'.$b->id, 'actor_id' => $owner->id],
            ['post_id' => $b->id, 'new_status' => '#'.$c->id, 'actor_id' => $owner->id],
        ], $trail);
    }

    public function test_duplicates_link_to_the_canonical_request_only_when_both_are_public_and_votes_stay(): void
    {
        $board = Board::factory()->create();
        $owner = $board->workspace->owner;
        $canonical = Post::factory()->create(['board_id' => $board->id, 'title' => 'Canonical dark mode']);
        $dupe = Post::factory()->approved()->create(['board_id' => $board->id, 'title' => 'Night theme']);
        Vote::query()->create(['post_id' => $dupe->id, 'user_id' => User::factory()->create()->id]);

        $this->patchPost($owner, $dupe, ['action' => 'duplicate', 'duplicate_of' => $canonical->id])->assertSessionHasNoErrors();
        $this->get(route('posts.show', [$board->slug, $dupe->id]))->assertDontSee('Canonical dark mode');

        $this->patchPost($owner, $canonical, ['action' => 'moderate', 'moderation' => 'approved']);
        $this->get(route('posts.show', [$board->slug, $dupe->id]))->assertSee('This request is a duplicate of')->assertSee('Canonical dark mode');

        $this->assertSame(1, $dupe->votes()->count());
        $this->assertSame(0, $canonical->votes()->count());

        $this->patchPost($owner, $dupe, ['action' => 'duplicate', 'duplicate_of' => null])->assertSessionHasNoErrors();
        $this->assertNull($dupe->fresh()->duplicate_of);
    }

    public function test_comment_moderation_controls_what_is_public(): void
    {
        $post = Post::factory()->approved()->create();
        $comment = $post->comments()->create(['author_id' => User::factory()->create()->id, 'body' => 'Plus one from us', 'moderation' => 'pending']);
        $manager = $this->memberOf($post->board->workspace, Role::Manager);
        $url = route('manage.comments.update', [$post->board->workspace->slug, $comment->id]);

        $this->actingAs($manager)->patch($url, ['moderation' => 'approved'])->assertStatus(303);
        $this->get(route('posts.show', [$post->board->slug, $post->id]))->assertSee('Plus one from us');
        $this->patch($url, ['moderation' => 'hidden'])->assertSessionHasErrors('reason');
        $this->patch($url, ['moderation' => 'hidden', 'reason' => 'Spam link'])->assertStatus(303);
        $this->get(route('posts.show', [$post->board->slug, $post->id]))->assertDontSee('Plus one from us');
    }

    /** S-T02 for FeedBoard: another workspace's posts and comments are a 404 and stay unchanged. */
    public function test_managers_cannot_reach_another_workspaces_requests(): void
    {
        $theirs = Post::factory()->create(['title' => 'Their pending idea']);
        $comment = $theirs->comments()->create(['body' => 'x', 'moderation' => 'pending']);
        $theirBoard = $theirs->board;
        $mine = Workspace::factory()->create();
        $me = $this->memberOf($mine, Role::Manager);

        $this->actingAs($me);
        $this->get(route('manage.posts.show', [$mine->slug, $theirs->id]))->assertNotFound();
        $this->patch(route('manage.posts.update', [$mine->slug, $theirs->id]), ['action' => 'moderate', 'moderation' => 'approved'])->assertNotFound();
        $this->patch(route('manage.comments.update', [$mine->slug, $comment->id]), ['moderation' => 'approved'])->assertNotFound();
        $this->get(route('manage.boards.edit', [$mine->slug, $theirBoard->id]))->assertNotFound();
        $this->post(route('manage.releases.store', $mine->slug), ['board_id' => $theirBoard->id, 'title' => 'x', 'body' => 'x', 'post_ids' => [$theirs->id]])->assertSessionHasErrors('board_id');
        $this->get(route('manage.moderation', $mine->slug))->assertDontSee('Their pending idea');
        $this->patch(route('manage.posts.update', [$theirBoard->workspace->slug, $theirs->id]), ['action' => 'moderate', 'moderation' => 'approved'])->assertNotFound();

        $this->assertSame(Moderation::Pending, $theirs->fresh()->moderation);
        $this->assertSame('pending', $comment->fresh()->moderation->value);
        $this->assertSame(0, StatusEvent::query()->count());
    }

    public function test_members_without_the_manager_role_cannot_moderate(): void
    {
        $post = Post::factory()->create();
        $member = $this->memberOf($post->board->workspace, Role::Member);

        $this->patchPost($member, $post, ['action' => 'moderate', 'moderation' => 'approved'])->assertForbidden();
        $this->get(route('manage.moderation', $post->board->workspace->slug))->assertForbidden();
        $this->assertSame(Moderation::Pending, $post->fresh()->moderation);
    }

    public function test_manager_screens_render(): void
    {
        $post = Post::factory()->create(['title' => 'Render me']);
        $post->comments()->create(['body' => 'A comment', 'moderation' => 'pending']);
        $ws = $post->board->workspace;
        $this->actingAs($ws->owner);

        $this->get(route('manage.boards.index', $ws->slug))->assertOk()->assertSee($post->board->title);
        $this->get(route('manage.boards.create', $ws->slug))->assertOk();
        $this->get(route('manage.boards.edit', [$ws->slug, $post->board_id]))->assertOk();
        $this->get(route('manage.moderation', $ws->slug))->assertOk()->assertSee('Render me')->assertSee('A comment');
        $this->get(route('manage.posts.index', [$ws->slug, 'moderation' => 'pending']))->assertOk()->assertSee('Render me');
        $this->get(route('manage.posts.show', [$ws->slug, $post->id]))->assertOk()->assertSee('Render me');
        $this->get(route('manage.releases', $ws->slug))->assertOk();
        $this->get(route('workspaces.show', $ws->slug))->assertSee('Moderation');
    }
}
