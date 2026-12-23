<?php

namespace App\Http\Controllers\Feedback;

use App\Http\Controllers\Controller;
use App\Models\BoardViewer;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The link in a private board access email. It never grants access by itself: it remembers
 * which address was invited, so that address can create an account in invite-only mode,
 * and sends the person to the right place.
 */
class BoardAccessController extends Controller
{
    public function show(Request $request, string $token, Settings $settings): RedirectResponse|Response
    {
        $viewer = BoardViewer::findByToken($token)?->load('board');

        if (! $viewer || ! $viewer->board->enabled || ! $viewer->board->isPrivate()) {
            return response()->view('subscriptions.message', [
                'title' => 'This link no longer works',
                'message' => 'The board may have been made public, closed, or your access removed. Ask the team that sent it.',
            ], 404);
        }

        $user = $request->user();
        if ($user) {
            if (User::normalizeEmail($user->email) !== $viewer->email) {
                return response()->view('subscriptions.message', [
                    'title' => 'Signed in with another address',
                    'message' => 'This access is for '.$viewer->email.'. Sign out and sign in with that address to see the board.',
                ], 403);
            }

            return redirect()->route('boards.show', $viewer->board->slug)->setStatusCode(303);
        }

        $request->session()->put('board_viewer.id', $viewer->getKey());
        $request->session()->put('url.intended', route('boards.show', $viewer->board->slug));

        $hasAccount = User::query()->where('email', $viewer->email)->exists();
        if (! $hasAccount && in_array($settings->registrationMode(), ['open', 'invite'], true)) {
            return redirect()->route('register')->with('status', 'Create an account with '.$viewer->email.' to see '.$viewer->board->title.'.')->setStatusCode(303);
        }

        return redirect()->route('login')->with('status', 'Sign in with '.$viewer->email.' to see '.$viewer->board->title.'.')->setStatusCode(303);
    }
}
