<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Models\Comment;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Validation\ValidationException;

class ModerateComment
{
    public function handle(User $actor, Comment $comment, Moderation $to, ?string $reason = null): Comment
    {
        if ($to === Moderation::Hidden && blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for hiding this comment.']);
        }
        if (! $comment->moderation->canBecome($to)) {
            throw ValidationException::withMessages(['moderation' => "A {$comment->moderation->value} comment cannot be marked {$to->value}."]);
        }

        $comment->forceFill([
            'moderation' => $to,
            'hidden_reason' => $to === Moderation::Hidden ? $reason : null,
        ])->save();

        ActivityLogger::record($comment->post->board->workspace, $actor, 'comment.'.$to->value, $comment);

        return $comment;
    }
}
