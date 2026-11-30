<?php

namespace App\Jobs;

use App\Models\Article;
use App\Services\ArticleContentExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExtractArticleContent implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $uniqueFor = 3600;

    /**
     * Create an article extraction job.
     *
     * @param  Article  $article  The article whose canonical page should be fetched.
     */
    public function __construct(public Article $article) {}

    /**
     * Extract and store readable canonical article content.
     *
     * @param  ArticleContentExtractor  $extractor  The extraction service.
     */
    public function handle(ArticleContentExtractor $extractor): void
    {
        $extractor->extract($this->article);
    }

    /**
     * Identify the article whose queued extraction should be unique.
     *
     * @return string The unique queue lock key.
     */
    public function uniqueId(): string
    {
        return "article:{$this->article->id}";
    }
}
