<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Feed extends Model
{
    protected $attributes = [
        'subscribed' => true,
    ];

    protected $fillable = [
        'title',
        'xml_url',
        'subscribed',
        'html_url',
        'format',
        'last_fetched_at',
        'failure_count',
        'health_status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'subscribed' => 'boolean',
            'last_fetched_at' => 'datetime',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * Return the recorded refresh attempts for this feed.
     */
    public function refreshes(): HasMany
    {
        return $this->hasMany(FeedRefresh::class);
    }
}
