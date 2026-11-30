<?php

namespace App\Console\Commands;

use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use Illuminate\Console\Command;

class QueueArticleExtraction extends Command
{
    protected $signature = 'sinora:queue-article-extraction';

    protected $description = 'Queue extraction for articles that still use feed content';

    /**
     * Queue pending article extraction in bounded database batches.
     *
     * @return int The command exit status.
     */
    public function handle(): int
    {
        $queued = 0;
        Article::query()
            ->where('content_source', 'feed')
            ->whereIn('extraction_status', ['pending', 'failed'])
            ->chunkById(100, function ($articles) use (&$queued): void {
                foreach ($articles as $article) {
                    ExtractArticleContent::dispatch($article);
                    $queued++;
                }
            });

        $this->info("Queued {$queued} article extraction jobs.");

        return self::SUCCESS;
    }
}
