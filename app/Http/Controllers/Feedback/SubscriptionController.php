<?php

namespace App\Http\Controllers\Feedback;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Subscription;
use App\Support\PublicBoards;
use App\Support\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    /**
     * Follow a board, or one request with ?post=. A signed-in account with a verified address
     * follows at once. A visitor gets a confirmation link and always sees the same answer.
     */
    public function store(Request $request, string $board): RedirectResponse
    {
        $board = PublicBoards::board($board, $request->user());
        $data = $request->validate([
            'post' => ['nullable', 'integer'],
            'email' => [$request->user() ? 'nullable' : 'required', 'email:rfc', 'max:254'],
        ]);
        $post = isset($data['post']) ? PublicBoards::post($board, $data['post']) : null;
        $back = $this->back($board, $post);

        $user = $request->user();
        if ($user) {
            if (! $user->hasVerifiedEmail()) {
                return redirect()->to($back)->with('status', 'Verify your email address first, then follow.')->setStatusCode(303);
            }
            Subscriptions::follow($user, $board, $post);

            return redirect()->to($back)->with('status', ($post ? 'You follow this request.' : 'You follow this board.').' Updates go to '.$user->email.'.')->setStatusCode(303);
        }

        Subscriptions::request($board, $post, $data['email']);

        return redirect()->to($back)
            ->with('status', 'Check your inbox. If the address can get updates, we sent a link to confirm them. Nothing else is sent until you use it.')
            ->setStatusCode(303);
    }

    public function destroy(Request $request, string $board): RedirectResponse
    {
        $board = PublicBoards::board($board, $request->user());
        $data = $request->validate(['post' => ['nullable', 'integer']]);
        $post = isset($data['post']) ? Post::query()->where('board_id', $board->id)->whereKey((int) $data['post'])->firstOrFail() : null;

        Subscriptions::unfollow($request->user(), $board, $post);

        return redirect()->to($this->back($board, $post))->with('status', $post ? 'You no longer follow this request.' : 'You no longer follow this board.')->setStatusCode(303);
    }

    /** The emailed link shows a button: link scanners that open it confirm nothing. */
    public function confirmShow(string $token): View|Response
    {
        $subscription = $this->find($token);
        if (! $subscription) {
            return $this->invalid();
        }

        return view('subscriptions.confirm', ['subscription' => $subscription, 'token' => $token, 'what' => $this->what($subscription)]);
    }

    public function confirm(string $token): View|Response
    {
        $subscription = $this->find($token);
        if (! $subscription || $subscription->unsubscribed_at) {
            return $this->invalid();
        }
        Subscriptions::confirm($subscription);

        return view('subscriptions.message', [
            'title' => 'Updates confirmed',
            'message' => 'You will get an email when '.$this->what($subscription).' changes. Every email has a link to stop them.',
        ]);
    }

    public function unsubscribeShow(string $token): View|Response
    {
        $subscription = $this->find($token);
        if (! $subscription) {
            return $this->invalid();
        }

        return view('subscriptions.unsubscribe', ['subscription' => $subscription, 'token' => $token, 'what' => $this->what($subscription)]);
    }

    /**
     * One click from the email page, or the RFC 8058 POST a mail app sends from the
     * List-Unsubscribe header. Neither carries a CSRF token: the secret token is the proof.
     */
    public function unsubscribe(Request $request, string $token): View|Response
    {
        $subscription = $this->find($token);
        if (! $subscription) {
            return $this->invalid();
        }
        Subscriptions::unsubscribe($subscription);

        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response('Unsubscribed.', 200)->header('Content-Type', 'text/plain');
        }

        return view('subscriptions.unsubscribe', ['subscription' => $subscription->refresh(), 'token' => $token, 'what' => $this->what($subscription), 'done' => true]);
    }

    public function unsubscribeEverywhere(string $token): View|Response
    {
        $subscription = $this->find($token);
        if (! $subscription) {
            return $this->invalid();
        }
        $count = Subscriptions::unsubscribeEverywhere($subscription->email);

        return view('subscriptions.message', [
            'title' => 'All updates stopped',
            'message' => $count > 0
                ? 'This address gets no more update emails from '.config('app.name').'.'
                : 'This address was not getting any other update emails.',
        ]);
    }

    private function find(string $token): ?Subscription
    {
        return Subscription::findByToken($token)?->load(['board', 'post']);
    }

    private function what(Subscription $subscription): string
    {
        if ($subscription->post) {
            return $subscription->post->isPublic() ? 'the request "'.$subscription->post->title.'"' : 'a request on '.$subscription->board->title;
        }

        return 'the '.$subscription->board->title.' board';
    }

    private function invalid(): Response
    {
        return response()->view('subscriptions.message', [
            'title' => 'This link no longer works',
            'message' => 'It may have expired or been replaced by a newer email. You can follow the board again from its page.',
        ], 404);
    }

    private function back($board, ?Post $post): string
    {
        return $post ? route('posts.show', [$board->slug, $post->id]).'#follow' : route('boards.show', $board->slug).'#follow';
    }
}
