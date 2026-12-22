<?php

namespace App\Http\Controllers\Manage;

use App\Actions\Feedback\PublishRelease;
use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Changelog;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReleaseController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('manageFeedback', $workspace);
        $boards = Board::query()->where('workspace_id', $workspace->id)->orderBy('title')->get();
        $board = $boards->firstWhere('id', (int) $request->query('board')) ?? $boards->first();

        return view('manage.releases', [
            'workspace' => $workspace,
            'boards' => $boards,
            'board' => $board,
            'shipped' => $board ? $board->posts()->where('moderation', Moderation::Approved->value)->where('status', PostStatus::Shipped->value)->withCount('changelogs')->orderByDesc('id')->get() : collect(),
            'releases' => Changelog::query()->whereIn('board_id', $boards->pluck('id'))->with('board')->withCount('posts')->orderByDesc('published_at')->limit(50)->get(),
        ]);
    }

    /** POST /w/{ws}/releases: validate the selected requests, then publish a dated entry. */
    public function store(Request $request, CurrentWorkspace $current, PublishRelease $publish): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageFeedback', $workspace);

        $data = $request->validate([
            'board_id' => ['required', 'integer', Rule::exists('boards', 'id')->where('workspace_id', $workspace->id)],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'published_on' => ['nullable', 'date_format:Y-m-d'],
            'post_ids' => ['required', 'array', 'min:1', 'max:100'],
            'post_ids.*' => ['integer'],
        ], ['post_ids.required' => 'Select at least one shipped request.'], ['body' => 'summary']);

        $board = Board::query()->findOrFail($data['board_id']);
        $changelog = $publish->handle($request->user(), $board, $data, $data['post_ids']);

        return redirect()->route('manage.releases', [$workspace->slug, 'board' => $board->id])
            ->with('status', "Published “{$changelog->title}”.")->setStatusCode(303);
    }
}
