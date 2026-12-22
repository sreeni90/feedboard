<?php

namespace App\Actions\Feedback;

use App\Models\Post;
use App\Models\User;
use App\Models\Vote;

/**
 * One vote per user and post, enforced by the unique (post_id, user_id) key.
 * Both operations are idempotent, so retries and concurrent requests settle
 * on the same state.
 */
class ToggleVote
{
    public function cast(User $user, Post $post): int
    {
        Vote::query()->insertOrIgnore([
            'post_id' => $post->getKey(),
            'user_id' => $user->getKey(),
            'created_at' => now(),
        ]);

        return $this->total($post);
    }

    public function remove(User $user, Post $post): int
    {
        Vote::query()->where('post_id', $post->getKey())->where('user_id', $user->getKey())->delete();

        return $this->total($post);
    }

    /** Public totals always count current rows. */
    public function total(Post $post): int
    {
        return Vote::query()->where('post_id', $post->getKey())->count();
    }
}
