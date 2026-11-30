<?php

namespace App\Console\Commands;

use App\Jobs\RefreshFeed;
use App\Models\Feed;
use Illuminate\Console\Command;

class RefreshFeeds extends Command
{
    protected $signature = 'sinora:refresh-feeds';

    protected $description = 'Refresh all Sinora feeds';

    /**
     * Dispatch one refresh job for each configured feed.
     */
    public function handle(): int
    {
        $queued = 0;
        Feed::query()->where('subscribed', true)->each(function (Feed $feed) use (&$queued): void {
            RefreshFeed::dispatch($feed);
            $queued++;
        });
        $this->info("Queued {$queued} feed refresh jobs.");

        return self::SUCCESS;
    }
}
