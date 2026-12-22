<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Category extends Model
{
    protected $fillable = ['slug', 'name'];

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }
}
