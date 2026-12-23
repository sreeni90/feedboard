<?php

namespace App\Http\Middleware;

use App\Models\Board;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->user() || $request->routeIs('install.*', 'invitations.*', 'password.*', 'subscriptions.*', 'unsubscribe.*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        // Links that carry a token never pass it on to another site.
        if ($request->routeIs('subscriptions.confirm*', 'unsubscribe.*')) {
            $headers->set('Referrer-Policy', 'no-referrer');
        }

        // Pages of a private board stay out of search engines and shared caches.
        $board = $request->attributes->get('feedboard.board');
        if ($board instanceof Board && $board->isPrivate()) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
