<?php

namespace App\Http\Controllers\Manage;

use App\Actions\Feedback\ModerateComment;
use App\Enums\Moderation;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Comment;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    public function update(Request $request, CurrentWorkspace $current, string $comment, ModerateComment $moderate): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $boardIds = Board::query()->where('workspace_id', $current->workspace->id)->pluck('id');
        $comment = Comment::query()->whereKey((int) $comment)->whereHas('post', fn ($q) => $q->whereIn('board_id', $boardIds))->firstOrFail();

        $data = $request->validate([
            'moderation' => ['required', Rule::enum(Moderation::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $moderate->handle($request->user(), $comment, Moderation::from($data['moderation']), $data['reason'] ?? null);

        $target = $request->input('return') === 'queue'
            ? route('manage.moderation', $current->workspace->slug)
            : route('manage.posts.show', [$current->workspace->slug, $comment->post_id]);

        return redirect()->to($target)->with('status', 'Comment '.$data['moderation'].'.')->setStatusCode(303);
    }
}
