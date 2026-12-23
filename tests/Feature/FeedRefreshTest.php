<?php

namespace Tests\Feature;

use App\Exceptions\FeedRefreshException;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Models\FeedRefresh;
use App\Services\FeedRefreshService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
        $this->assertDatabaseHas('feed_refreshes', [
            'feed_id' => $feed->id,
            'status' => 'failed',
            'error' => 'HTTP 503 response from feed.',
            'retryable' => true,
        ]);
    }

    /**
     * Verify that a successful refresh records its article count and completion.
     */
    public function test_successful_refresh_records_history(): void
    {
        Queue::fake();
        Http::fake(['https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
            </item></channel></rss>
            XML)]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        app(FeedRefreshService::class)->refresh($feed);

        $this->assertDatabaseHas('feed_refreshes', [
            'feed_id' => $feed->id,
            'status' => 'succeeded',
            'articles_count' => 1,
            'error' => null,
        ]);
    }

    /**
     * Verify that a publisher changing an item's GUID does not duplicate its URL.
     */
    public function test_refresh_matches_an_existing_article_by_url_when_its_guid_changes(): void
    {
        Queue::fake();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        Http::fake(['https://example.test/feed.xml' => Http::sequence()
            ->push(<<<'XML'
                <rss version="2.0"><channel><title>Example</title><item>
                    <guid>old-guid</guid><title>First article</title><link>https://example.test/one</link>
                </item></channel></rss>
                XML)
            ->push(<<<'XML'
                <rss version="2.0"><channel><title>Example</title><item>
                    <guid>new-guid</guid><title>Updated article</title><link>https://example.test/one</link>
                </item></channel></rss>
                XML)]);

        $refresh = app(FeedRefreshService::class);
        $refresh->refresh($feed);
        $refresh->refresh($feed);

        $this->assertDatabaseCount('articles', 1);
        $this->assertDatabaseHas('articles', [
            'feed_id' => $feed->id,
            'guid' => 'new-guid',
            'title' => 'Updated article',
            'url' => 'https://example.test/one',
        ]);
    }

    /**
     * Verify that old refresh history is removed with the existing daily cleanup.
     */
    public function test_old_refresh_history_is_pruned(): void
    {
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $refresh = FeedRefresh::create([
            'feed_id' => $feed->id,
            'status' => 'succeeded',
            'started_at' => now()->subDays(31),
            'completed_at' => now()->subDays(31),
        ]);
        $refresh->timestamps = false;
        $refresh->created_at = now()->subDays(31);
        $refresh->updated_at = now()->subDays(31);
        $refresh->save();

        $this->artisan('sinora:prune-sync-mutations')->assertSuccessful();

        $this->assertDatabaseMissing('feed_refreshes', ['id' => $refresh->id]);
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
