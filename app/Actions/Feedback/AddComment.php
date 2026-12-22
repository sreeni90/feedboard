<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class AddComment
{
    /**
     * Comments wait for moderation. A manager of the board's workspace
     * answers as the team, which is published at once.
     */
    public function handle(User $author, Post $post, string $body, ?string $key = null): Comment
    {
        if ($key && $existing = $this->existing($author, $key)) {
            return $existing;
        }

        $byTeam = $author->can('manageFeedback', $post->board->workspace);

        try {
            return $post->comments()->create([
                'author_id' => $author->getKey(),
                'body' => $body,
                'moderation' => $byTeam ? Moderation::Approved : Moderation::Pending,
                'by_team' => $byTeam,
                'submission_key' => $key,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->existing($author, (string) $key) ?? throw $e;
        }
    }

    private function existing(User $author, string $key): ?Comment
    {
        return Comment::query()->where('author_id', $author->getKey())->where('submission_key', $key)->first();
    }
}
