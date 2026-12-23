<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One handled webhook delivery, kept 30 days so redeliveries are recognised. */
class GitHubEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'github_events';

    protected $guarded = ['id'];
}
