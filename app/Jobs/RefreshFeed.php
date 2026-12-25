<?php

namespace App\Jobs;

use App\Exceptions\FeedRefreshException;
use App\Models\Feed;
use App\Services\FeedRefreshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RefreshFeed implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    /**
     * Create a feed refresh job.
     *
     * @param  Feed  $feed  The feed whose articles should be ingested.
     */
    public function __construct(public Feed $feed)
    {
        // Keep new feed items ahead of the article-extraction backlog.
        $this->onQueue('feeds');
    }

    /**
     * Ingest the feed through the shared refresh service.
     *
     * @param  FeedRefreshService  $refresh  The feed refresh service.
     */
    public function handle(FeedRefreshService $refresh): void
    {
        try {
            $refresh->refresh($this->feed);
        } catch (Throwable $exception) {
            if ($exception instanceof FeedRefreshException && ! $exception->retryable) {
                $this->markFailed($exception);

                return;
            }

            $this->feed->refresh();
            $this->feed->update([
                'health_status' => $this->attempts() < $this->tries ? 'pending' : 'error',
                'last_error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    /**
     * Identify the feed whose queued refresh should be unique.
     *
     * @return string The unique queue lock key.
     */
    public function uniqueId(): string
    {
        return "feed:{$this->feed->id}";
    }

    /**
     * Return the delay between the three refresh attempts.
     *
     * @return array<int> Retry delays in seconds.
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Persist the final failure after Laravel exhausts the retry attempts.
     *
     * @param  Throwable  $exception  The final refresh failure.
     */
    public function failed(Throwable $exception): void
    {
        $this->markFailed($exception);
    }

    /**
     * Persist a final refresh failure without changing retry state.
     *
     * @param  Throwable  $exception  The final refresh failure.
     */
    private function markFailed(Throwable $exception): void
    {
        $this->feed->refresh();
        $this->feed->update([
            'health_status' => 'error',
            'last_error' => $exception->getMessage(),
        ]);
    }
}
