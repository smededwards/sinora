<?php

namespace App\Jobs;

use App\Models\Feed;
use App\Services\FeedRefreshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RefreshFeed implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Create a feed refresh job.
     *
     * @param  Feed  $feed  The feed whose articles should be ingested.
     */
    public function __construct(public Feed $feed) {}

    /**
     * Ingest the feed through the shared refresh service.
     *
     * @param  FeedRefreshService  $refresh  The feed refresh service.
     */
    public function handle(FeedRefreshService $refresh): void
    {
        $refresh->refresh($this->feed);
    }
}
