<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleState extends Model
{
    protected $fillable = ['user_id', 'article_id', 'is_read', 'is_saved', 'downloaded_at', 'client_updated_at'];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'is_saved' => 'boolean',
            'downloaded_at' => 'datetime',
            'client_updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
