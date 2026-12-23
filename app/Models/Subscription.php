<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One address following one board or one request. Confirmed by the emailed link,
 * or at once when a signed-in account with a verified address follows with that address.
 */
class Subscription extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'token_encrypted' => 'encrypted',
        ];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => User::normalizeEmail($value));
    }

    public static function targetFor(Board $board, ?Post $post): string
    {
        return $post ? 'post:'.$post->getKey() : 'board:'.$board->getKey();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        if (strlen($token) < 40 || strlen($token) > 80) {
            return null;
        }

        return static::query()->where('token_hash', self::hashToken($token))->first();
    }

    /** Give the row a fresh token. Returns the plain token. */
    public function issueToken(): string
    {
        $token = Str::random(48);
        $this->token_hash = self::hashToken($token);
        $this->token_encrypted = $token;

        return $token;
    }

    public function token(): string
    {
        return (string) $this->token_encrypted;
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }
}
