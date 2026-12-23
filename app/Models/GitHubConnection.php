<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One board synced with one GitHub repository. The token and secret never leave the server. */
class GitHubConnection extends Model
{
    protected $table = 'github_connections';

    protected $guarded = ['id'];

    protected $hidden = ['token_encrypted', 'webhook_secret_encrypted'];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'webhook_secret_encrypted' => 'encrypted',
            'repository_private' => 'boolean',
            'sync_status' => 'boolean',
            'sync_comments' => 'boolean',
            'last_event_at' => 'datetime',
        ];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(GitHubLink::class, 'github_connection_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(GitHubEvent::class, 'github_connection_id');
    }

    public function token(): string
    {
        return (string) $this->token_encrypted;
    }

    public function webhookSecret(): string
    {
        return (string) $this->webhook_secret_encrypted;
    }

    public function webhookUrl(): string
    {
        return route('github.webhook', $this->webhook_key);
    }

    /** Comments from a private board are copied only to a private repository. */
    public function mayCopyComments(): bool
    {
        return $this->sync_comments && ($this->board->visibility !== Board::PRIVATE || $this->repository_private);
    }
}
