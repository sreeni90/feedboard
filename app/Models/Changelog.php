<?php

namespace App\Models;

use App\Enums\Moderation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Changelog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class)->orderBy('posts.id');
    }

    /** Linked requests a visitor may follow: hidden posts drop out of public release links. */
    public function publicPosts(): BelongsToMany
    {
        return $this->posts()->where('posts.moderation', Moderation::Approved->value);
    }
}
