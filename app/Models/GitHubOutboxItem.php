<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change waiting to be sent to GitHub: a comment, or closing or reopening the issue. */
class GitHubOutboxItem extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $table = 'github_outbox';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_try_at' => 'datetime', 'lease_until' => 'datetime', 'done_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(GitHubLink::class, 'github_link_id');
    }
}
