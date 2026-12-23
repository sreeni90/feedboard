<?php

namespace App\Models;

use App\Enums\Moderation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['moderation' => Moderation::class, 'by_team' => 'boolean', 'github_comment_id' => 'integer'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function fromGitHub(): bool
    {
        return $this->source === 'github';
    }

    /** The name shown with the comment. */
    public function authorName(): string
    {
        if ($this->fromGitHub()) {
            return '@'.($this->github_author ?: 'unknown').' on GitHub';
        }

        return $this->author?->name ?? 'Former user';
    }
}
