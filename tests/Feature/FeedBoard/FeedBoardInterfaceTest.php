<?php

namespace Tests\Feature\FeedBoard;

use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S-T08 (markup part) for FeedBoard's public and manager pages, with long labels. */
class FeedBoardInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private function assertAccessibleMarkup(string $html, string $page): void
    {
        $this->assertStringContainsString('href="#main"', $html, "$page has a skip link");
        $this->assertStringContainsString('id="main"', $html, "$page has a main landmark");
        $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $html, "$page sets the viewport");

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $control) {
            $id = $control->getAttribute('id');
            $labelled = $id !== '' && $xpath->query("//label[@for='$id']")->length > 0;
            $this->assertTrue($labelled || $control->hasAttribute('aria-label'), "$page: control {$control->getAttribute('name')} has a label");
        }
        foreach ($xpath->query('//button') as $button) {
            $this->assertNotSame('', trim($button->textContent), "$page: buttons have visible text");
        }
        $this->assertStringContainsString('break-words', $html, "$page wraps long text");
    }

    public function test_public_and_manager_pages_are_labelled(): void
    {
        $long = trim(str_repeat('Remarkably long feature request title ', 4));
        $board = Board::factory()->create(['title' => trim(str_repeat('Long board name ', 6))]);
        $board->categories()->create(['name' => 'Integrations', 'slug' => 'integrations']);
        $post = Post::factory()->approved()->status(PostStatus::Shipped)->create(['board_id' => $board->id, 'title' => substr($long, 0, 160)]);
        $post->comments()->create(['body' => 'Pending', 'moderation' => 'pending']);
        Post::factory()->create(['board_id' => $board->id]);
        $ws = $board->workspace;

        $public = [route('home'), route('boards.show', $board->slug), route('posts.show', [$board->slug, $post->id]), route('boards.roadmap', $board->slug), route('boards.changelog', $board->slug)];
        foreach ($public as $url) {
            $this->assertAccessibleMarkup($this->get($url)->assertOk()->getContent(), "guest $url");
            $this->assertAccessibleMarkup($this->actingAs(User::factory()->create())->get($url)->assertOk()->getContent(), "signed-in $url");
            auth()->logout();
        }

        $manager = [route('manage.boards.index', $ws->slug), route('manage.boards.edit', [$ws->slug, $board->id]), route('manage.moderation', $ws->slug), route('manage.posts.index', $ws->slug), route('manage.posts.show', [$ws->slug, $post->id]), route('manage.releases', $ws->slug)];
        foreach ($manager as $url) {
            $html = $this->actingAs($ws->owner)->get($url)->assertOk()->getContent();
            $this->assertAccessibleMarkup($html, $url);
            $this->assertStringContainsString('aria-current="page"', $html, "$url marks the current page");
        }
    }

    public function test_release_errors_are_announced(): void
    {
        $board = Board::factory()->create();
        $planned = Post::factory()->approved()->status(PostStatus::Planned)->create(['board_id' => $board->id, 'title' => 'Not yet']);

        $html = $this->actingAs($board->workspace->owner)->followingRedirects()->from(route('manage.releases', $board->workspace->slug))
            ->post(route('manage.releases.store', $board->workspace->slug), ['board_id' => $board->id, 'title' => 'R', 'body' => 'B', 'post_ids' => [$planned->id]])
            ->getContent();

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('“Not yet” (#'.$planned->id.') is Planned, not shipped.', $html);
    }
}
