<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedRefresh extends Model
{
    protected $fillable = [
        'feed_id',
        'status',
        'articles_count',
        'error',
        'retryable',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'retryable' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Return the feed that this refresh belongs to.
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }
}
