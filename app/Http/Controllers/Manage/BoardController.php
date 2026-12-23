<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Moderation;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use App\Support\Outbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        return view('manage.boards.form', ['workspace' => $current->workspace, 'board' => new Board(['enabled' => true, 'visibility' => Board::PUBLIC])]);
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

        $board = $this->find($current, $board)->load(['categories', 'viewers', 'githubConnection']);

        return view('manage.boards.form', [
            'workspace' => $current->workspace,
            'board' => $board,
            'followers' => [
                'board' => $board->subscriptions()->active()->whereNull('post_id')->count(),
                'posts' => $board->subscriptions()->active()->whereNotNull('post_id')->count(),
            ],
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $data = $this->validated($request, $board);

        $wasVisibility = $board->visibility;
        $board->fill($data);
        if (! empty($data['slug'])) {
            $board->slug = $data['slug'];
        }
        $board->save();
        $board->bumpPublicVersion();
        ActivityLogger::record($current->workspace, $request->user(), 'board.updated', $board, ['name' => $board->title]);
        if ($wasVisibility !== $board->visibility) {
            ActivityLogger::record($current->workspace, $request->user(), 'board.visibility', $board, ['kind' => $board->visibility]);
        }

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

    /** Give people outside the workspace read access to a private board, one address per line or comma. */
    public function storeViewers(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);

        $emails = collect(preg_split('/[\s,;]+/', (string) $request->input('emails'), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($e) => User::normalizeEmail($e))->unique()->values();
        $request->merge(['email_list' => $emails->all()]);
        $request->validate([
            'email_list' => ['required', 'array', 'min:1', 'max:50'],
            'email_list.*' => ['email:rfc', 'max:254'],
        ], [
            'email_list.required' => 'Enter at least one email address.',
            'email_list.max' => 'Add at most 50 addresses at a time.',
            'email_list.*.email' => ':input is not a valid email address.',
        ]);

        $added = 0;
        foreach ($emails as $email) {
            DB::transaction(function () use ($board, $email, $request, $current, &$added) {
                if ($board->viewers()->where('email', $email)->exists()) {
                    return;
                }
                $viewer = $board->viewers()->make(['email' => $email, 'added_by' => $request->user()->getKey()]);
                $viewer->issueToken();
                $viewer->save();
                $added++;
                ActivityLogger::record($current->workspace, $request->user(), 'board.viewer_added', $board, ['email' => $email]);
                if ($board->isPrivate()) {
                    Outbox::sendAfterCommit(Outbox::record($current->workspace, 'board_access:'.$viewer->getKey(), $email, 'board_access', $viewer));
                }
            });
        }

        $message = $added === 0 ? 'Those people already have access.' : trans_choice(':count person added.|:count people added.', $added);

        return redirect()->to(route('manage.boards.edit', [$current->workspace->slug, $board->id]).'#access')->with('status', $message)->setStatusCode(303);
    }

    /** Removing a person ends their access on their next request and stops their emails from this board. */
    public function destroyViewer(Request $request, CurrentWorkspace $current, string $board, string $viewer): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $record = $board->viewers()->whereKey((int) $viewer)->firstOrFail();
        $record->delete();
        $board->bumpPublicVersion();
        ActivityLogger::record($current->workspace, $request->user(), 'board.viewer_removed', $board, ['email' => $record->email]);

        return redirect()->to(route('manage.boards.edit', [$current->workspace->slug, $board->id]).'#access')->with('status', $record->email.' can no longer see this board.')->setStatusCode(303);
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
            'visibility' => ['sometimes', 'required', Rule::in([Board::PUBLIC, Board::PRIVATE])],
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
