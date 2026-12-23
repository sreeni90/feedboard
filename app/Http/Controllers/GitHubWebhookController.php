<?php

namespace App\Http\Controllers;

use App\Models\GitHubConnection;
use App\Support\GitHub\WebhookHandler;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /github/webhook/{key}. The body is checked against the X-Hub-Signature-256 HMAC
 * before anything is read from it. Each GitHub delivery id is handled once.
 */
class GitHubWebhookController extends Controller
{
    public function __invoke(Request $request, string $key, WebhookHandler $handler): JsonResponse
    {
        $connection = GitHubConnection::query()->with('board')->where('webhook_key', $key)->first();
        if (! $connection) {
            return response()->json(['error' => 'Unknown webhook.'], 404);
        }

        $body = $request->getContent();
        if (strlen($body) > (int) config('feedboard.github.max_webhook_kilobytes') * 1024) {
            return response()->json(['error' => 'Payload too large.'], 413);
        }

        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', $body, $connection->webhookSecret());
        if (! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Invalid signature.'], 401);
        }

        $delivery = (string) $request->header('X-GitHub-Delivery', '');
        $event = (string) $request->header('X-GitHub-Event', '');
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $delivery) || ! preg_match('/^[a-z_]{1,40}$/', $event)) {
            return response()->json(['error' => 'Missing GitHub headers.'], 400);
        }

        // GitHub sends JSON, or a form field named payload when the hook is set to that type.
        $payload = str_starts_with((string) $request->header('Content-Type'), 'application/x-www-form-urlencoded')
            ? json_decode((string) $request->input('payload'), true)
            : json_decode($body, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'The body is not JSON.'], 400);
        }

        try {
            $record = $connection->events()->create([
                'delivery_id' => $delivery,
                'event' => $event,
                'action' => substr((string) ($payload['action'] ?? ''), 0, 40) ?: null,
                'result' => 'processing',
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['result' => 'already_handled']);
        }

        try {
            $result = DB::transaction(fn () => $handler->handle($connection, $event, $payload));
        } catch (\Throwable $e) {
            // Forget the delivery, so GitHub's own redelivery can try again.
            $record->delete();
            throw $e;
        }

        $record->forceFill(['result' => $result])->save();
        $connection->forceFill(['last_event_at' => now()])->save();

        return response()->json(['result' => $result]);
    }
}
