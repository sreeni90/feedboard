<?php

namespace App\Http\Controllers\Feedback;

use App\Actions\Feedback\AddComment;
use App\Http\Controllers\Controller;
use App\Support\PublicBoards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    /** Hidden, pending or disabled-board posts are 404 and nothing is stored. */
    public function store(Request $request, string $post, AddComment $add): RedirectResponse
    {
        $post = PublicBoards::anyPost($post, $request->user());
        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'submission_key' => ['nullable', 'uuid'],
        ], [], ['body' => 'comment']);

        $comment = $add->handle($request->user(), $post, $data['body'], $data['submission_key'] ?? null);

        return redirect()->route('posts.show', [$post->board->slug, $post->id])
            ->with('status', $comment->by_team ? 'Your team reply is published.' : 'Thanks. Your comment will appear once it is approved.')
            ->setStatusCode(303);
    }
}
