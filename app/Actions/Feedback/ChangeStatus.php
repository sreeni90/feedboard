<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeStatus
{
    public function handle(User $actor, Post $post, PostStatus $to, ?string $explanation = null): Post
    {
        $explanation = filled($explanation) ? trim($explanation) : null;

        DB::transaction(function () use ($actor, $post, $to, $explanation) {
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

            StatusEvent::query()->create([
                'post_id' => $fresh->getKey(),
                'actor_id' => $actor->getKey(),
                'kind' => 'status',
                'old_status' => $from->value,
                'new_status' => $to->value,
                'explanation' => $explanation,
                'public' => true,
                'changed_at' => now(),
            ]);

            ActivityLogger::record($fresh->board->workspace, $actor, 'post.status', $fresh, ['kind' => $to->value]);
            $post->setRawAttributes($fresh->getAttributes(), true);
        });

        $post->board->bumpPublicVersion();

        return $post;
    }
}
