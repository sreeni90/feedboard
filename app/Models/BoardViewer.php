<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Someone outside the workspace who may read one private board. */
class BoardViewer extends Model
{
    protected $fillable = ['email', 'added_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['token_encrypted' => 'encrypted'];
    }

    public static function findByToken(string $token): ?self
    {
        if (strlen($token) < 40 || strlen($token) > 80) {
            return null;
        }

        return static::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /** Returns the plain token for the access email. */
    public function issueToken(): string
    {
        $token = Str::random(48);
        $this->token_hash = hash('sha256', $token);
        $this->token_encrypted = $token;

        return $token;
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => User::normalizeEmail($value));
    }
}
