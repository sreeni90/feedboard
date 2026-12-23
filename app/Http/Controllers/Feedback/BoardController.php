<?php

namespace App\Http\Controllers\Feedback;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vote;
use App\Support\BoardAccess;
use App\Support\PublicBoards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BoardController extends Controller
{
    /** Public boards, plus the private boards this person may read. */
    public function index(Request $request): View
    {
        return view('feedback.boards', [
            'boards' => BoardAccess::visibleBoardsQuery($request->user())->withCount(['posts' => fn ($q) => $q->public()])->orderBy('title')->get(),
        ]);
    }

    /** Search and sort approved requests only. */
    public function show(Request $request, string $board): View
    {
        $board = PublicBoards::board($board, request()->user());
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,votes'],
            'category' => ['nullable', 'string', 'max:64'],
        ]);

        $sort = $request->query('sort', 'newest');
        $search = trim((string) $request->query('q', ''));
        $category = $request->filled('category') ? $board->categories()->where('slug', $request->query('category'))->first() : null;

        $posts = $board->posts()->public()
            ->with(['category', 'author:id,name'])
            ->withCount('votes')
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like));
            })
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->when($sort === 'votes', fn ($q) => $q->orderByDesc('votes_count'))
            // Stable secondary sort, so equal vote counts never shuffle between pages.
            ->orderByDesc('posts.id')
            ->paginate(20)
            ->withQueryString();

        $voted = $request->user()
            ? Vote::query()->where('user_id', $request->user()->id)->whereIn('post_id', $posts->pluck('id'))->pluck('post_id')->flip()
            : collect();

        return view('feedback.board', [
            'board' => $board,
            'posts' => $posts,
            'voted' => $voted,
            'search' => $search,
            'sort' => $sort,
            'category' => $category,
            'categories' => $board->categories,
            'total' => $board->posts()->public()->count(),
            'submissionKey' => (string) Str::uuid(),
            'following' => $request->user() !== null && Subscription::query()->active()
                ->where('target', Subscription::targetFor($board, null))->where('email', User::normalizeEmail($request->user()->email))->exists(),
        ]);
    }

    /** Cached per board and public version; any public change starts a new version. */
    public function roadmap(string $board): View
    {
        $board = PublicBoards::board($board, request()->user());

        $columns = Cache::remember($board->cacheKey('roadmap'), now()->addHour(), function () use ($board) {
            $posts = $board->posts()->public()
                ->whereIn('status', array_map(fn ($s) => $s->value, PostStatus::roadmap()))
                ->with(['changelogs' => fn ($q) => $q->orderByDesc('published_at')])
                ->orderByDesc('posts.id')
                ->get();

            return collect(PostStatus::roadmap())->mapWithKeys(fn (PostStatus $status) => [
                $status->value => $posts->where('status', $status)->map(fn (Post $post) => [
                    'id' => $post->id,
                    'title' => $post->title,
                    'release' => ($c = $post->changelogs->first()) ? ['slug' => $c->slug, 'title' => $c->title, 'date' => $c->published_on->toDateString()] : null,
                ])->values()->all(),
            ])->all();
        });

        return view('feedback.roadmap', ['board' => $board, 'columns' => $columns]);
    }
}
