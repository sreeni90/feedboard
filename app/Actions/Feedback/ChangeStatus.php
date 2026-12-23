<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\GitHub\IssueSync;
use App\Support\Subscriptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeStatus
{
    /**
     * @param  ?User  $actor  null when the change came from GitHub.
     * @param  string  $source  feedboard, or github for changes read from a linked issue (not sent back).
     */
    public function handle(?User $actor, Post $post, PostStatus $to, ?string $explanation = null, string $source = 'feedboard'): Post
    {
        $explanation = filled($explanation) ? trim($explanation) : null;

        DB::transaction(function () use ($actor, $post, $to, $explanation, $source) {
            $fresh = Post::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();
            $from = $fresh->status;

            if ($fresh->moderation !== Moderation::Approved) {
                throw ValidationException::withMessages(['status' => 'Approve the request before changing its status.']);
            }
            if (! $from->canBecome($to)) {
                throw ValidationException::withMessages(['status' => "A request cannot move from {$from->label()} to {$to->label()}."]);
            }
            if ($to->needsExplanation($from) && ! $explanation) {
                throw ValidationException::withMessages(['explanation' => 'Give a public explanation when you decline or reopen a request.']);
            }

            $fresh->status = $to;
            $fresh->save();

            $event = StatusEvent::query()->create([
                'post_id' => $fresh->getKey(),
                'actor_id' => $actor?->getKey(),
                'kind' => 'status',
                'old_status' => $from->value,
                'new_status' => $to->value,
                'explanation' => $explanation,
                'public' => true,
                'changed_at' => now(),
            ]);

            ActivityLogger::record($fresh->board->workspace, $actor, 'post.status', $fresh, ['kind' => $to->value]);

            // Followers hear about it, and a linked GitHub issue is closed or reopened to match.
            Subscriptions::statusChanged($event, $fresh, $actor);
            if ($source !== 'github') {
                IssueSync::statusChanged($fresh, $from, $to, $event);
            }

            $post->setRawAttributes($fresh->getAttributes(), true);
        });

        $post->board->bumpPublicVersion();

        return $post;
    }
}
