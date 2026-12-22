<?php

namespace App\Actions\Feedback;

use App\Models\Board;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links a request to the canonical one, or clears the link. Votes stay where
 * they were cast: nothing is transferred between duplicates.
 */
class MarkDuplicate
{
    public function handle(User $actor, Post $post, ?int $canonicalId): Post
    {
        DB::transaction(function () use ($actor, $post, $canonicalId) {
            // One duplicate edit per board at a time, so two requests cannot close a cycle together.
            Board::query()->whereKey($post->board_id)->lockForUpdate()->first();
            $fresh = Post::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();
            $from = $fresh->duplicate_of;

            if ($canonicalId !== null) {
                $this->validateTarget($fresh, $canonicalId);
            }

            if ((int) $from === (int) $canonicalId) {
                return;
            }

            $fresh->duplicate_of = $canonicalId;
            $fresh->save();

            StatusEvent::query()->create([
                'post_id' => $fresh->getKey(),
                'actor_id' => $actor->getKey(),
                'kind' => 'duplicate',
                'old_status' => $from ? '#'.$from : null,
                'new_status' => $canonicalId ? '#'.$canonicalId : null,
                'public' => false,
                'changed_at' => now(),
            ]);

            ActivityLogger::record($fresh->board->workspace, $actor, $canonicalId ? 'post.duplicate' : 'post.duplicate_cleared', $fresh);
            $post->setRawAttributes($fresh->getAttributes(), true);
        });

        $post->board->bumpPublicVersion();

        return $post;
    }

    private function validateTarget(Post $post, int $canonicalId): void
    {
        if ($canonicalId === (int) $post->getKey()) {
            throw ValidationException::withMessages(['duplicate_of' => 'A request cannot be a duplicate of itself.']);
        }

        $canonical = Post::query()->whereKey($canonicalId)->first();
        if (! $canonical || (int) $canonical->board_id !== (int) $post->board_id) {
            throw ValidationException::withMessages(['duplicate_of' => 'Choose a request on the same board.']);
        }

        // Follow the canonical chain; reaching this post again would store a cycle.
        $seen = [];
        $next = $canonical->duplicate_of;
        while ($next !== null) {
            if ((int) $next === (int) $post->getKey() || isset($seen[$next])) {
                throw ValidationException::withMessages(['duplicate_of' => "Request #{$canonicalId} already points back to this request, so the link would form a cycle."]);
            }
            $seen[$next] = true;
            $next = Post::query()->whereKey($next)->value('duplicate_of');
        }
    }
}
