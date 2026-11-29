<?php

namespace App\Console\Commands;

use App\Services\FeedRefreshService;
use Illuminate\Console\Command;

class RefreshFeeds extends Command
{
    protected $signature = 'sinora:refresh-feeds';

    protected $description = 'Refresh all Sinora feeds';

    public function handle(FeedRefreshService $refresh): int
    {
        $articles = $refresh->refresh();
        $this->info("Stored {$articles} articles.");

        return self::SUCCESS;
    }
}
