<?php

namespace App\Models;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Support\BoardAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Post extends Model
{
    use HasFactory;

    // Moderation, status, duplicate links and authorship are written by actions only.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'moderation' => Moderation::class,
            'status' => PostStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function canonical(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(StatusEvent::class);
    }

    public function changelogs(): BelongsToMany
    {
        return $this->belongsToMany(Changelog::class);
    }

    public function githubLink(): HasOne
    {
        return $this->hasOne(GitHubLink::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Approved posts on an enabled board this person may read: public boards for
     * everyone, private boards for workspace members and invited people.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->where('posts.moderation', Moderation::Approved->value)
            ->whereIn('posts.board_id', BoardAccess::visibleBoardIds($user));
    }

    /** Approved posts on an enabled board: the only posts a visitor may learn about. */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('posts.moderation', Moderation::Approved->value)
            ->whereHas('board', fn (Builder $q) => $q->where('enabled', true));
    }

    public function isPublic(): bool
    {
        return $this->moderation === Moderation::Approved && $this->board?->enabled;
    }

    /** The canonical request is linked only when both posts are public. */
    public function publicCanonical(): ?self
    {
        if (! $this->duplicate_of || ! $this->isPublic()) {
            return null;
        }

        $canonical = $this->canonical;

        return $canonical && $canonical->isPublic() ? $canonical : null;
    }
}
