<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A04-02: public list and detail show approved content only. */
class PublicBoardTest extends TestCase
{
    use RefreshDatabase;

    /** A04-T02: no title, count or snippet reveals a pending post. */
    public function test_search_for_a_pending_title_reveals_nothing(): void
    {
        $board = Board::factory()->create();
        Post::factory()->approved()->create(['board_id' => $board->id, 'title' => 'Calendar sync', 'body' => 'Sync with Google']);
        $pending = Post::factory()->create(['board_id' => $board->id, 'title' => 'Zebra secret launch', 'body' => 'Codename Zebra stays private']);
        Post::factory()->hidden()->create(['board_id' => $board->id, 'title' => 'Zebra hidden spam', 'body' => 'Zebra spam']);

        // The search box echoes the visitor's own words; nothing else about the post may appear.
        $this->get(route('boards.show', [$board->slug, 'q' => 'Zebra secret launch']))->assertOk()
            ->assertDontSee('Codename')->assertDontSee(route('posts.show', [$board->slug, $pending->id]))->assertSee('0 matching requests');

        $this->get(route('boards.show', [$board->slug, 'q' => 'Zebra']))->assertDontSee('Zebra secret')->assertDontSee('Zebra hidden')->assertSee('0 matching requests');
        $this->get(route('boards.show', $board->slug))->assertSee('1 request')->assertDontSee('2 requests')->assertDontSee('Zebra');
        $this->get(route('home'))->assertSee('1 request');
        $this->get(route('posts.show', [$board->slug, $pending->id]))->assertNotFound();

        // Signed-in users, the author included, see no more than visitors.
        $this->actingAs($pending->author)->get(route('boards.show', [$board->slug, 'q' => 'Zebra']))->assertDontSee('Zebra secret');
    }

    public function test_sorting_by_votes_is_stable_and_search_matches_title_and_body(): void
    {
        $board = Board::factory()->create();
        [$a, $b, $c] = Post::factory()->approved()->count(3)->sequence(
            ['title' => 'Alpha request', 'body' => 'about exports'],
            ['title' => 'Beta request', 'body' => 'about imports'],
            ['title' => 'Gamma request', 'body' => 'about exports too'],
        )->create(['board_id' => $board->id]);

        foreach (User::factory()->count(2)->create() as $user) {
            Vote::query()->create(['post_id' => $b->id, 'user_id' => $user->id]);
        }
        Vote::query()->create(['post_id' => $a->id, 'user_id' => User::factory()->create()->id]);
        Vote::query()->create(['post_id' => $c->id, 'user_id' => User::factory()->create()->id]);

        // b has 2 votes; a and c tie on 1 and fall back to the newer id first.
        $this->get(route('boards.show', [$board->slug, 'sort' => 'votes']))->assertSeeInOrder(['Beta request', 'Gamma request', 'Alpha request']);
        $this->get(route('boards.show', $board->slug))->assertSeeInOrder(['Gamma request', 'Beta request', 'Alpha request']);
        $this->get(route('boards.show', [$board->slug, 'q' => 'exports']))->assertSee('Alpha request')->assertSee('Gamma request')->assertDontSee('Beta request');
        $this->get(route('boards.show', [$board->slug, 'q' => '%']))->assertSee('0 matching requests');
        $this->get(route('boards.show', [$board->slug, 'sort' => 'random']))->assertSessionHasErrors('sort');
    }

    public function test_category_filter_and_one_category_per_request(): void
    {
        $board = Board::factory()->create();
        $api = $board->categories()->create(['name' => 'API', 'slug' => 'api']);
        $ui = $board->categories()->create(['name' => 'Interface', 'slug' => 'ui']);
        Post::factory()->approved()->create(['board_id' => $board->id, 'category_id' => $api->id, 'title' => 'Webhooks']);
        Post::factory()->approved()->create(['board_id' => $board->id, 'category_id' => $ui->id, 'title' => 'Bigger buttons']);

        $this->get(route('boards.show', [$board->slug, 'category' => 'api']))->assertSee('Webhooks')->assertDontSee('Bigger buttons');
    }

    public function test_detail_shows_public_fields_and_approved_comments_only(): void
    {
        $board = Board::factory()->create();
        $author = User::factory()->create(['name' => 'Ravi', 'email' => 'ravi@example.org']);
        $post = Post::factory()->approved()->create(['board_id' => $board->id, 'author_id' => $author->id, 'title' => 'Offline mode', 'status' => PostStatus::Planned]);
        $post->comments()->create(['author_id' => $author->id, 'body' => 'Approved thought', 'moderation' => 'approved']);
        $post->comments()->create(['author_id' => $author->id, 'body' => 'Pending thought', 'moderation' => 'pending']);
        $post->comments()->create(['author_id' => $author->id, 'body' => 'Hidden thought', 'moderation' => 'hidden']);
        $post->statusEvents()->create(['kind' => 'moderation', 'old_status' => 'pending', 'new_status' => 'approved', 'explanation' => 'internal note', 'public' => false, 'changed_at' => now()]);

        $this->get(route('posts.show', [$board->slug, $post->id]))->assertOk()
            ->assertSee('Offline mode')->assertSee('Ravi')->assertSee('Planned')->assertSee('Approved thought')
            ->assertDontSee('ravi@example.org')->assertDontSee('Pending thought')->assertDontSee('Hidden thought')->assertDontSee('internal note');

        // A post is only reachable under its own board.
        $other = Board::factory()->create();
        $this->get(route('posts.show', [$other->slug, $post->id]))->assertNotFound();
    }

    public function test_hidden_posts_and_posts_on_disabled_boards_are_not_found(): void
    {
        $hidden = Post::factory()->hidden()->create();
        $this->get(route('posts.show', [$hidden->board->slug, $hidden->id]))->assertNotFound();

        $board = Board::factory()->disabled()->create();
        $post = Post::factory()->approved()->create(['board_id' => $board->id]);
        $this->get(route('posts.show', [$board->slug, $post->id]))->assertNotFound();
        $this->actingAs(User::factory()->create())->put(route('votes.update', $post->id))->assertNotFound();
        $this->assertSame(0, Vote::query()->count());
    }
}
