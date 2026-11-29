<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Article extends Model
{
    protected $fillable = [
        'feed_id',
        'guid',
        'title',
        'url',
        'author',
        'content',
        'content_source',
        'extraction_status',
        'extraction_error',
        'extracted_at',
        'image_url',
        'published_at',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'extracted_at' => 'datetime'];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    public function states(): HasMany
    {
        return $this->hasMany(ArticleState::class);
    }
}
