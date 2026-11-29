<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Capture extends Model
{
    protected $fillable = ['user_id', 'url', 'url_hash', 'title', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
