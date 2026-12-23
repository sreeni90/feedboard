<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Subscriptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModeratePost
{
    public function handle(User $actor, Post $post, Moderation $to, ?string $reason = null): Post
    {
        if ($to === Moderation::Hidden && blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for hiding this request.']);
        }

        DB::transaction(function () use ($actor, $post, $to, $reason) {
            $fresh = Post::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();
            $from = $fresh->moderation;

            if (! $from->canBecome($to)) {
                throw ValidationException::withMessages(['moderation' => "A {$from->value} request cannot be marked {$to->value}."]);
            }

            $fresh->moderation = $to;
            $fresh->hidden_reason = $to === Moderation::Hidden ? $reason : null;
            if ($to === Moderation::Approved && ! $fresh->approved_at) {
                $fresh->approved_at = now();
            }
            $fresh->save();

            StatusEvent::query()->create([
                'post_id' => $fresh->getKey(),
                'actor_id' => $actor->getKey(),
                'kind' => 'moderation',
                'old_status' => $from->value,
                'new_status' => $to->value,
                'explanation' => $reason,
                'public' => false,
                'changed_at' => now(),
            ]);

            ActivityLogger::record($fresh->board->workspace, $actor, 'post.'.$to->value, $fresh, ['kind' => 'moderation']);

            // A new request is news for the board's followers the first time it is published.
            if ($from === Moderation::Pending && $to === Moderation::Approved) {
                Subscriptions::postApproved($fresh, $actor);
            }
            $post->setRawAttributes($fresh->getAttributes(), true);
        });

        // Hiding removes the post from search, roadmap, counters and release links.
        $post->board->bumpPublicVersion();

        return $post;
    }
}
