<?php

namespace App\Http\Controllers\Feedback;

use App\Actions\Feedback\SubmitPost;
use App\Enums\Moderation;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vote;
use App\Support\PublicBoards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    public function show(Request $request, string $board, string $post): View
    {
        $board = PublicBoards::board($board, request()->user());
        $post = PublicBoards::post($board, $post);
        $post->load(['author:id,name', 'category', 'canonical.board']);

        return view('feedback.post', [
            'board' => $board,
            'post' => $post,
            'votes' => $post->votes()->count(),
            'hasVoted' => $request->user() ? Vote::query()->where('post_id', $post->id)->where('user_id', $request->user()->id)->exists() : false,
            'comments' => $post->comments()->where('moderation', Moderation::Approved->value)->with('author:id,name')->orderBy('id')->get(),
            'updates' => $post->statusEvents()->where('kind', 'status')->where('public', true)->orderBy('changed_at')->orderBy('id')->get(),
            'releases' => $post->changelogs()->orderByDesc('published_at')->get(),
            'canonical' => $post->publicCanonical(),
            'submissionKey' => (string) Str::uuid(),
            'following' => $this->following($request, $board, $post),
        ]);
    }

    private function following(Request $request, $board, $post): bool
    {
        $user = $request->user();

        return $user !== null && Subscription::query()->active()
            ->where('target', Subscription::targetFor($board, $post))->where('email', User::normalizeEmail($user->email))->exists();
    }

    /** Verified accounts submit into the private review queue. */
    public function store(Request $request, string $board, SubmitPost $submit): RedirectResponse
    {
        $board = PublicBoards::board($board, request()->user());
        $data = $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('board_id', $board->id)],
            'submission_key' => ['nullable', 'uuid'],
            'follow' => ['boolean'],
        ], [], ['body' => 'description']);
        $data['follow'] = $request->boolean('follow');

        $submit->handle($request->user(), $board, $data, $data['submission_key'] ?? null);

        return redirect()->route('boards.show', $board->slug)
            ->with('status', 'Thanks. Your request is waiting for review and will appear here once it is approved.')
            ->setStatusCode(303);
    }
}
