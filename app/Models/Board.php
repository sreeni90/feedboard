<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Board extends Model
{
    use HasFactory;

    /** Slugs that would collide with fixed paths under /b. */
    public const RESERVED_SLUGS = ['new', 'search'];

    public const PUBLIC = 'public';

    public const PRIVATE = 'private';

    // workspace_id and public_version are set by the application, never from a request.
    protected $fillable = ['slug', 'title', 'description', 'enabled', 'visibility'];

    protected $attributes = ['visibility' => self::PUBLIC];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'public_version' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('name');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function changelogs(): HasMany
    {
        return $this->hasMany(Changelog::class);
    }

    public function viewers(): HasMany
    {
        return $this->hasMany(BoardViewer::class)->orderBy('email');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function githubConnection(): HasOne
    {
        return $this->hasOne(GitHubConnection::class);
    }

    public function isPrivate(): bool
    {
        return $this->visibility === self::PRIVATE;
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /** Start a new public cache generation, so no visitor sees a stale projection. */
    public function bumpPublicVersion(): void
    {
        static::query()->whereKey($this->getKey())->increment('public_version');
        $this->public_version = (int) static::query()->whereKey($this->getKey())->value('public_version');
    }

    public function cacheKey(string $view): string
    {
        return 'feedboard:'.$this->workspace_id.':board:'.$this->getKey().':v'.$this->public_version.':'.$view;
    }

    public static function normalizeSlug(string $value): string
    {
        return Str::slug(Str::limit($value, 60, ''));
    }

    public static function uniqueSlugFrom(string $value): string
    {
        $base = self::normalizeSlug($value) ?: 'board';
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-board';
        }

        $slug = $base;
        $i = 2;
        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
