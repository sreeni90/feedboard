<?php

namespace App\Http\Controllers\Feedback;

use App\Actions\Feedback\ToggleVote;
use App\Http\Controllers\Controller;
use App\Support\PublicBoards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VoteController extends Controller
{
    public function update(Request $request, string $post, ToggleVote $votes): JsonResponse|RedirectResponse
    {
        $post = PublicBoards::anyPost($post, $request->user());

        return $this->respond($request, $post, $votes->cast($request->user(), $post), true);
    }

    public function destroy(Request $request, string $post, ToggleVote $votes): JsonResponse|RedirectResponse
    {
        $post = PublicBoards::anyPost($post, $request->user());

        return $this->respond($request, $post, $votes->remove($request->user(), $post), false);
    }

    private function respond(Request $request, $post, int $total, bool $voted): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['votes' => $total, 'voted' => $voted]);
        }

        $back = $request->input('return') === 'board'
            ? route('boards.show', $post->board->slug)
            : route('posts.show', [$post->board->slug, $post->id]);

        return redirect()->to($back)->with('status', $voted ? 'Vote counted.' : 'Vote removed.')->setStatusCode(303);
    }
}
