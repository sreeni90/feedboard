<?php

namespace App\Http\Controllers\Feedback;

use App\Http\Controllers\Controller;
use App\Support\PublicBoards;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ChangelogController extends Controller
{
    public function index(string $board): View
    {
        $board = PublicBoards::board($board, request()->user());

        return view('feedback.changelog', [
            'board' => $board,
            'entries' => Cache::remember($board->cacheKey('changelog'), now()->addHour(), fn () => $this->entries($board)),
        ]);
    }

    public function show(string $board, string $changelog): View
    {
        $board = PublicBoards::board($board, request()->user());
        $entry = collect(Cache::remember($board->cacheKey('changelog'), now()->addHour(), fn () => $this->entries($board)))
            ->firstWhere('slug', $changelog);
        abort_unless($entry, 404);

        return view('feedback.release', ['board' => $board, 'entry' => $entry]);
    }

    /** Explicit public projection: hidden requests are left out of release links. */
    private function entries($board): array
    {
        return $board->changelogs()
            ->with('publicPosts:posts.id,posts.title')
            ->orderByDesc('published_on')->orderByDesc('id')
            ->get()
            ->map(fn ($c) => [
                'slug' => $c->slug,
                'title' => $c->title,
                'body' => $c->body,
                'date' => $c->published_on->toDateString(),
                'posts' => $c->publicPosts->map(fn ($p) => ['id' => $p->id, 'title' => $p->title])->all(),
            ])->all();
    }
}
