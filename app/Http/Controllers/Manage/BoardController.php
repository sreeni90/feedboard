<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Moderation;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BoardController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('manageFeedback', $workspace);

        $boards = $workspace->boards()->withCount([
            'posts as pending_count' => fn ($q) => $q->where('moderation', Moderation::Pending->value),
            'posts as public_count' => fn ($q) => $q->where('moderation', Moderation::Approved->value),
        ])->orderBy('title')->get();

        return view('manage.boards.index', [
            'workspace' => $workspace,
            'boards' => $boards,
            'response' => $this->responseRate($boards->pluck('id')->all()),
        ]);
    }

    public function create(CurrentWorkspace $current): View
    {
        $this->authorize('manageFeedback', $current->workspace);

        return view('manage.boards.form', ['workspace' => $current->workspace, 'board' => new Board(['enabled' => true])]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageFeedback', $workspace);
        $data = $this->validated($request);

        $board = new Board($data);
        $board->slug = $data['slug'] ?? Board::uniqueSlugFrom($data['title']);
        $board->workspace_id = $workspace->id;
        $board->save();
        ActivityLogger::record($workspace, $request->user(), 'board.created', $board, ['name' => $board->title]);

        return redirect()->route('manage.boards.edit', [$workspace->slug, $board->id])->with('status', 'Board created.')->setStatusCode(303);
    }

    public function edit(CurrentWorkspace $current, string $board): View
    {
        $this->authorize('manageFeedback', $current->workspace);

        return view('manage.boards.form', ['workspace' => $current->workspace, 'board' => $this->find($current, $board)->load('categories')]);
    }

    public function update(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $data = $this->validated($request, $board);

        $board->fill($data);
        if (! empty($data['slug'])) {
            $board->slug = $data['slug'];
        }
        $board->save();
        $board->bumpPublicVersion();
        ActivityLogger::record($current->workspace, $request->user(), 'board.updated', $board, ['name' => $board->title]);

        return redirect()->route('manage.boards.edit', [$current->workspace->slug, $board->id])->with('status', 'Board saved.')->setStatusCode(303);
    }

    public function storeCategory(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $slug = Str::slug($data['name']) ?: 'category';

        if ($board->categories()->where('slug', $slug)->exists()) {
            return back()->withErrors(['name' => 'This board already has that category.'])->withInput();
        }

        $board->categories()->create(['name' => $data['name'], 'slug' => $slug]);

        return redirect()->route('manage.boards.edit', [$current->workspace->slug, $board->id])->with('status', 'Category added.')->setStatusCode(303);
    }

    public function destroyCategory(CurrentWorkspace $current, string $board, string $category): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $board->categories()->whereKey((int) $category)->firstOrFail()->delete();
        $board->bumpPublicVersion();

        return redirect()->route('manage.boards.edit', [$current->workspace->slug, $board->id])->with('status', 'Category removed. Its requests now have no category.')->setStatusCode(303);
    }

    private function find(CurrentWorkspace $current, string $board): Board
    {
        return Board::query()->where('workspace_id', $current->workspace->id)->whereKey((int) $board)->firstOrFail();
    }

    private function validated(Request $request, ?Board $board = null): array
    {
        if ($request->filled('slug')) {
            $request->merge(['slug' => Board::normalizeSlug((string) $request->input('slug'))]);
        }

        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:64', 'alpha_dash', Rule::notIn(Board::RESERVED_SLUGS), Rule::unique('boards', 'slug')->ignore($board?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['boolean'],
        ]) + ['enabled' => $request->boolean('enabled')];
    }

    /**
     * Value metric: approved requests from the last 90 days that got a public
     * team response (a status note or a team comment) within seven days.
     */
    private function responseRate(array $boardIds): array
    {
        $posts = Post::query()->whereIn('board_id', $boardIds)
            ->where('moderation', Moderation::Approved->value)
            ->where('approved_at', '>=', now()->subDays(90))
            ->where('approved_at', '<=', now()->subDays(7))
            ->get(['id', 'approved_at']);

        $answered = $posts->filter(function (Post $post) {
            $limit = $post->approved_at->copy()->addDays(7);

            return StatusEvent::query()->where('post_id', $post->id)->where('public', true)->whereNotNull('explanation')->whereBetween('changed_at', [$post->approved_at, $limit])->exists()
                || Comment::query()->where('post_id', $post->id)->where('by_team', true)->whereBetween('created_at', [$post->approved_at, $limit])->exists();
        })->count();

        return ['answered' => $answered, 'total' => $posts->count()];
    }
}
