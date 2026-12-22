<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class SubmitPost
{
    /**
     * Every new request waits in the private review queue. A repeated
     * submission with the same form key returns the first post.
     */
    public function handle(User $author, Board $board, array $data, ?string $key = null): Post
    {
        if ($key && $existing = $this->existing($author, $key)) {
            return $existing;
        }

        try {
            return $board->posts()->create([
                'author_id' => $author->getKey(),
                'category_id' => $data['category_id'] ?? null,
                'title' => $data['title'],
                'body' => $data['body'],
                'moderation' => Moderation::Pending,
                'status' => PostStatus::Open,
                'submission_key' => $key,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent retry won the insert.
            return $this->existing($author, (string) $key) ?? throw $e;
        }
    }

    private function existing(User $author, string $key): ?Post
    {
        return Post::query()->where('author_id', $author->getKey())->where('submission_key', $key)->first();
    }
}
