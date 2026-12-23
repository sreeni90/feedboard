<?php

namespace App\Support;

use App\Models\Board;
use App\Models\Post;
use App\Models\User;

/**
 * Resolves records for the public pages. Anything this person may not see is a 404,
 * so a private board's address, titles and counts stay unknown to outsiders.
 */
class PublicBoards
{
    public static function board(string $slug, ?User $user): Board
    {
        $board = Board::query()->enabled()->where('slug', $slug)->first();

        abort_unless($board && BoardAccess::canView($user, $board), 404);
        request()->attributes->set('feedboard.board', $board);

        return $board;
    }

    public static function post(Board $board, string|int $id): Post
    {
        return $board->posts()->public()->whereKey((int) $id)->firstOrFail();
    }

    /** For routes that name only the post: its board must be readable by this person and the post approved. */
    public static function anyPost(string|int $id, ?User $user): Post
    {
        $post = Post::query()->public()->with('board')->whereKey((int) $id)->first();

        abort_unless($post && BoardAccess::canView($user, $post->board), 404);
        request()->attributes->set('feedboard.board', $post->board);

        return $post;
    }
}
