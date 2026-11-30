<?php

namespace Tests\Feature;

use App\Exceptions\FeedRefreshException;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Services\FeedRefreshService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeedRefreshTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify that an HTTP failure is persisted with a clear message and rethrown.
     */
    public function test_http_failures_are_clear_and_retryable(): void
    {
        Http::fake(['https://example.test/feed.xml' => Http::response('Service unavailable', 503)]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        try {
            app(FeedRefreshService::class)->refresh($feed);
            $this->fail('Expected the feed refresh to throw.');
        } catch (FeedRefreshException $exception) {
            $this->assertSame('HTTP 503 response from feed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'health_status' => 'error',
            'failure_count' => 1,
            'last_error' => 'HTTP 503 response from feed.',
        ]);
    }

    /**
     * Verify that queued refreshes use bounded exponential retry delays.
     */
    public function test_refresh_job_defines_retry_backoff(): void
    {
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $job = new RefreshFeed($feed);

        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300], $job->backoff());
        $this->assertSame("feed:{$feed->id}", $job->uniqueId());
    }

    /**
     * Verify that permanent feed failures are not retried by the queue job.
     */
    public function test_permanent_feed_failures_are_not_retried(): void
    {
        Http::fake(['https://example.test/feed.xml' => Http::response('Not found', 404)]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        (new RefreshFeed($feed))->handle(app(FeedRefreshService::class));

        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'health_status' => 'error',
            'failure_count' => 1,
            'last_error' => 'HTTP 404 response from feed.',
        ]);
    }

    /**
     * Verify that feed refresh rejects private network destinations.
     */
    public function test_private_feed_urls_are_not_requested(): void
    {
        Http::fake();
        $feed = Feed::create([
            'title' => 'Private feed',
            'xml_url' => 'http://127.0.0.1/feed.xml',
        ]);

        try {
            app(FeedRefreshService::class)->refresh($feed);
            $this->fail('Expected the feed refresh to throw.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('public IP address', $exception->getMessage());
        }

        Http::assertNothingSent();
        $feed->refresh();
        $this->assertSame('error', $feed->health_status);
        $this->assertStringContainsString('public IP address', $feed->last_error);
    }
}
