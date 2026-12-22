<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Changelog;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A04-05: roadmap and releases; shipped items link to a visible dated entry. */
class ReleaseTest extends TestCase
{
    use RefreshDatabase;

    private function publish(Board $board, array $postIds, array $extra = [])
    {
        return $this->actingAs($board->workspace->owner)->post(route('manage.releases.store', $board->workspace->slug), $extra + [
            'board_id' => $board->id,
            'title' => 'December release',
            'body' => 'Dark mode and exports.',
            'published_on' => '2026-12-20',
            'post_ids' => $postIds,
        ]);
    }

    public function test_shipped_requests_link_to_a_dated_release(): void
    {
        $board = Board::factory()->create();
        $shipped = Post::factory()->approved()->status(PostStatus::Shipped)->create(['board_id' => $board->id, 'title' => 'Dark mode']);
        Post::factory()->approved()->status(PostStatus::Planned)->create(['board_id' => $board->id, 'title' => 'Exports soon']);

        $this->publish($board, [$shipped->id])->assertStatus(303)->assertSessionHasNoErrors();

        $release = Changelog::query()->sole();
        $this->assertSame('december-release', $release->slug);
        $this->assertSame('2026-12-20', $release->published_on->toDateString());
        $this->assertSame([$shipped->id], $release->posts()->pluck('posts.id')->all());

        $this->get(route('boards.changelog', $board->slug))->assertOk()->assertSee('December release')->assertSee('Dec 20, 2026');
        $this->get(route('boards.release', [$board->slug, 'december-release']))->assertOk()->assertSee('Dark mode')
            ->assertSee(route('posts.show', [$board->slug, $shipped->id]), false);
        $this->get(route('boards.roadmap', $board->slug))->assertOk()
            ->assertSeeInOrder(['Planned', 'Exports soon', 'Shipped', 'Dark mode', 'December release', '2026-12-20']);
        $this->get(route('posts.show', [$board->slug, $shipped->id]))->assertSee('Released in')->assertSee('December release');
        $this->assertDatabaseHas('activity_logs', ['event' => 'release.published']);
    }

    /** A04-T05: an unshipped item is named in the error and nothing is published. */
    public function test_publishing_an_unshipped_item_names_it_and_publishes_nothing(): void
    {
        $board = Board::factory()->create();
        $shipped = Post::factory()->approved()->status(PostStatus::Shipped)->create(['board_id' => $board->id]);
        $planned = Post::factory()->approved()->status(PostStatus::Planned)->create(['board_id' => $board->id, 'title' => 'Still planned']);
        $hiddenShipped = Post::factory()->hidden()->status(PostStatus::Shipped)->create(['board_id' => $board->id, 'title' => 'Hidden but shipped']);
        $otherBoard = Post::factory()->approved()->status(PostStatus::Shipped)->create();

        $this->publish($board, [$shipped->id, $planned->id])
            ->assertSessionHasErrors(['post_ids.1' => "“Still planned” (#{$planned->id}) is Planned, not shipped."]);
        $this->publish($board, [$hiddenShipped->id])->assertSessionHasErrors('post_ids.0');
        $this->publish($board, [$otherBoard->id])->assertSessionHasErrors(['post_ids.0' => "Request #{$otherBoard->id} is not on this board."]);
        $this->publish($board, [])->assertSessionHasErrors('post_ids');

        $this->assertSame(0, Changelog::query()->count());
        $this->assertDatabaseCount('changelog_post', 0);
        $this->get(route('boards.changelog', $board->slug))->assertSee('No releases published yet.');
    }

    /** A04-T06: hiding an item after the roadmap was cached removes it from the next public view. */
    public function test_hiding_an_item_after_a_cached_roadmap_view_omits_it_everywhere(): void
    {
        $board = Board::factory()->create();
        $post = Post::factory()->approved()->status(PostStatus::Shipped)->create(['board_id' => $board->id, 'title' => 'Soon to vanish']);
        $this->publish($board, [$post->id])->assertSessionHasNoErrors();

        $this->get(route('boards.roadmap', $board->slug))->assertSee('Soon to vanish');
        $this->get(route('boards.release', [$board->slug, 'december-release']))->assertSee('Soon to vanish');
        $this->assertTrue(cache()->has($board->fresh()->cacheKey('roadmap')));

        $this->actingAs($board->workspace->owner)->patch(route('manage.posts.update', [$board->workspace->slug, $post->id]), [
            'action' => 'moderate', 'moderation' => 'hidden', 'reason' => 'Shipped by mistake',
        ])->assertStatus(303);

        auth()->logout();
        $this->get(route('boards.roadmap', $board->slug))->assertDontSee('Soon to vanish');
        $this->get(route('boards.release', [$board->slug, 'december-release']))->assertOk()->assertDontSee('Soon to vanish');
        $this->get(route('boards.show', [$board->slug, 'q' => 'vanish']))->assertDontSee('Soon to vanish')->assertSee('0 matching requests');
        $this->get(route('home'))->assertSee('0 requests');
    }

    public function test_status_change_refreshes_a_cached_roadmap(): void
    {
        $board = Board::factory()->create();
        $post = Post::factory()->approved()->create(['board_id' => $board->id, 'title' => 'Bulk edit']);

        $this->get(route('boards.roadmap', $board->slug))->assertDontSee('Bulk edit');
        $this->actingAs($board->workspace->owner)->patch(route('manage.posts.update', [$board->workspace->slug, $post->id]), ['action' => 'status', 'status' => 'in_progress'])->assertStatus(303);
        $this->get(route('boards.roadmap', $board->slug))->assertSeeInOrder(['In progress', 'Bulk edit']);
    }
}
