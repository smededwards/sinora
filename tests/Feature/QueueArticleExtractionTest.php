<?php

namespace Tests\Feature;

use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use App\Models\Feed;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueueArticleExtractionTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify that feed excerpts can be queued for extraction without requeueing
     * articles that already have extracted content.
     */
    public function test_pending_and_failed_feed_articles_are_queued(): void
    {
        Queue::fake();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $pending = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'pending',
            'title' => 'Pending article',
            'url' => 'https://example.test/pending',
            'content_source' => 'feed',
            'extraction_status' => 'pending',
        ]);
        $failed = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'failed',
            'title' => 'Failed article',
            'url' => 'https://example.test/failed',
            'content_source' => 'feed',
            'extraction_status' => 'failed',
        ]);
        Article::create([
            'feed_id' => $feed->id,
            'guid' => 'extracted',
            'title' => 'Extracted article',
            'url' => 'https://example.test/extracted',
            'content_source' => 'extracted',
            'extraction_status' => 'available',
        ]);

        $this->artisan('sinora:queue-article-extraction')
            ->expectsOutput('Queued 2 article extraction jobs.')
            ->assertSuccessful();

        Queue::assertPushed(ExtractArticleContent::class, 2);
        Queue::assertPushed(ExtractArticleContent::class, fn (ExtractArticleContent $job): bool => $job->article->is($pending));
        Queue::assertPushed(ExtractArticleContent::class, fn (ExtractArticleContent $job): bool => $job->article->is($failed));
    }
}
