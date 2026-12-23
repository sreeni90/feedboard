<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request linked to one GitHub issue in its board's repository. */
class GitHubLink extends Model
{
    protected $table = 'github_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime', 'issue_number' => 'integer'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GitHubConnection::class, 'github_connection_id');
    }
}
