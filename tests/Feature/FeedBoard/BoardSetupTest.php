<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\Moderation;
use App\Enums\Role;
use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A04-01: boards and categories; submitted requests enter a private review queue. */
class BoardSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_creates_a_board_and_categories(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);

        $this->actingAs($manager)->post(route('manage.boards.store', $workspace->slug), [
            'title' => 'Product ideas', 'description' => 'Tell us what to build.', 'enabled' => '1',
            'workspace_id' => 999, 'public_version' => 50,
        ])->assertStatus(303);

        $board = Board::query()->sole();
        $this->assertSame($workspace->id, $board->workspace_id);
        $this->assertSame('product-ideas', $board->slug);
        $this->assertSame(1, $board->public_version);
        $this->assertTrue($board->enabled);

        $this->post(route('manage.categories.store', [$workspace->slug, $board->id]), ['name' => 'Integrations'])->assertStatus(303);
        $this->post(route('manage.categories.store', [$workspace->slug, $board->id]), ['name' => 'Integrations'])->assertSessionHasErrors('name');
        $this->assertSame(['integrations'], $board->categories()->pluck('slug')->all());

        $this->get(route('boards.show', 'product-ideas'))->assertOk()->assertSee('Product ideas')->assertSee('Integrations');
        $this->assertDatabaseHas('activity_logs', ['workspace_id' => $workspace->id, 'event' => 'board.created']);
    }

    public function test_board_slugs_are_unique_and_reserved_words_are_refused(): void
    {
        $workspace = Workspace::factory()->create();
        Board::factory()->create(['slug' => 'ideas']);
        $this->actingAs($workspace->owner);

        $this->post(route('manage.boards.store', $workspace->slug), ['title' => 'X', 'slug' => 'ideas'])->assertSessionHasErrors('slug');
        $this->post(route('manage.boards.store', $workspace->slug), ['title' => 'X', 'slug' => 'new'])->assertSessionHasErrors('slug');
        $this->post(route('manage.boards.store', $workspace->slug), ['title' => 'Ideas'])->assertStatus(303);
        $this->assertDatabaseHas('boards', ['slug' => 'ideas-2']);
    }

    public function test_plain_members_and_outsiders_cannot_manage_boards(): void
    {
        $workspace = Workspace::factory()->create();
        $board = Board::factory()->create(['workspace_id' => $workspace->id]);
        $member = $this->memberOf($workspace);
        $outsider = User::factory()->create();

        $this->actingAs($member)->get(route('manage.boards.index', $workspace->slug))->assertForbidden();
        $this->post(route('manage.boards.store', $workspace->slug), ['title' => 'Mine'])->assertForbidden();
        $this->put(route('manage.boards.update', [$workspace->slug, $board->id]), ['title' => 'Mine'])->assertForbidden();

        $this->actingAs($outsider)->get(route('manage.boards.index', $workspace->slug))->assertNotFound();
        $this->assertSame(1, Board::query()->count());
    }

    public function test_a_submitted_request_waits_in_the_private_queue(): void
    {
        $board = Board::factory()->create();
        $category = $board->categories()->create(['name' => 'API', 'slug' => 'api']);
        $customer = User::factory()->create(['name' => 'Asha Customer']);

        $this->actingAs($customer)->post(route('posts.store', $board->slug), [
            'title' => 'Dark mode please', 'body' => 'My eyes hurt at night.', 'category_id' => $category->id,
            'moderation' => 'approved', 'status' => 'shipped', 'board_id' => 999,
        ])->assertStatus(303)->assertSessionHas('status');

        $post = Post::query()->sole();
        $this->assertSame(Moderation::Pending, $post->moderation);
        $this->assertSame('open', $post->status->value);
        $this->assertSame($board->id, $post->board_id);
        $this->assertSame($customer->id, $post->author_id);

        $this->get(route('boards.show', $board->slug))->assertDontSee('Dark mode please');
        $this->get(route('posts.show', [$board->slug, $post->id]))->assertNotFound();

        $this->actingAs($board->workspace->owner)->get(route('manage.moderation', $board->workspace->slug))
            ->assertOk()->assertSee('Dark mode please')->assertSee('Asha Customer');
    }

    public function test_submission_needs_a_verified_account_and_a_category_from_the_same_board(): void
    {
        $board = Board::factory()->create();
        $other = Board::factory()->create();
        $foreign = $other->categories()->create(['name' => 'Elsewhere', 'slug' => 'elsewhere']);

        $this->post(route('posts.store', $board->slug), ['title' => 'Guest idea', 'body' => 'x'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('posts.store', $board->slug), ['title' => 'Unverified idea', 'body' => 'x'])->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())
            ->post(route('posts.store', $board->slug), ['title' => 'Wrong category', 'body' => 'x', 'category_id' => $foreign->id])->assertSessionHasErrors('category_id');

        $this->assertSame(0, Post::query()->count());
    }

    public function test_disabled_boards_accept_nothing_and_show_nothing(): void
    {
        $board = Board::factory()->disabled()->create();
        Post::factory()->approved()->create(['board_id' => $board->id, 'title' => 'Secret roadmap']);

        $this->get(route('boards.show', $board->slug))->assertNotFound();
        $this->get(route('boards.roadmap', $board->slug))->assertNotFound();
        $this->get(route('home'))->assertDontSee($board->title);
        $this->actingAs(User::factory()->create())
            ->post(route('posts.store', $board->slug), ['title' => 'Hello there', 'body' => 'x'])->assertNotFound();
        $this->assertSame(1, Post::query()->count());
    }

    /** S-T05: repeating the same submission creates one request. */
    public function test_repeated_submission_with_the_same_key_creates_one_request(): void
    {
        $board = Board::factory()->create();
        $key = (string) Str::uuid();
        $this->actingAs(User::factory()->create());

        $payload = ['title' => 'Export to CSV', 'body' => 'For finance.', 'submission_key' => $key];
        $this->post(route('posts.store', $board->slug), $payload)->assertStatus(303);
        $this->post(route('posts.store', $board->slug), $payload)->assertStatus(303);

        $this->assertSame(1, Post::query()->count());
    }

    public function test_an_empty_description_names_the_field_people_see(): void
    {
        $board = Board::factory()->create();

        $this->actingAs(User::factory()->create())->from(route('boards.show', $board->slug))
            ->post(route('posts.store', $board->slug), ['title' => 'Dark mode please', 'body' => ''])
            ->assertSessionHasErrors(['body' => 'The description field is required.']);
    }
}
