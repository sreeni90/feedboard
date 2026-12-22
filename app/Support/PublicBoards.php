<?php

namespace App\Support;

use App\Models\Board;
use App\Models\Post;

/** Resolves public records. Anything a visitor may not see is a 404. */
class PublicBoards
{
    public static function board(string $slug): Board
    {
        return Board::query()->enabled()->where('slug', $slug)->firstOrFail();
    }

    public static function post(Board $board, string|int $id): Post
    {
        return $board->posts()->public()->whereKey((int) $id)->firstOrFail();
    }

    /** For routes that name only the post: its board must be enabled and the post approved. */
    public static function anyPost(string|int $id): Post
    {
        return Post::query()->public()->with('board')->whereKey((int) $id)->firstOrFail();
    }
}
