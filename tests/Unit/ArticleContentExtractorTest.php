<?php

namespace Tests\Unit;

use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use App\Models\Feed;
use App\Services\ArticleContentExtractor;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleContentExtractorTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify that page chrome is removed while the readable article is retained.
     */
    public function test_it_extracts_a_readable_article_fragment(): void
    {
        $paragraph = str_repeat('This is the article body with useful reading content. ', 8);
        $html = "<html><body><nav>Navigation</nav><main><h1>Headline</h1><p>{$paragraph}</p></main><footer>Footer</footer></body></html>";

        $content = app(ArticleContentExtractor::class)->extractHtml($html, 'https://example.test/articles/one');

        $this->assertNotNull($content);
        $this->assertStringContainsString('Headline', $content);
        $this->assertStringContainsString('article body', $content);
        $this->assertStringNotContainsString('Navigation', $content);
        $this->assertStringNotContainsString('Footer', $content);
    }

    /**
     * Verify that short or non-readable pages do not replace the feed excerpt.
     */
    public function test_it_rejects_a_short_page(): void
    {
        $content = app(ArticleContentExtractor::class)->extractHtml(
            '<html><body><main><p>Too short.</p></main></body></html>',
            'https://example.test/short',
        );

        $this->assertNull($content);
    }

    /**
     * Verify that a failed fetch leaves the feed-provided excerpt available.
     */
    public function test_failed_fetch_preserves_the_feed_excerpt(): void
    {
        Http::fake(['https://example.test/article' => Http::response('', 503)]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'one',
            'title' => 'Example article',
            'url' => 'https://example.test/article',
            'content' => '<p>Feed excerpt</p>',
            'content_source' => 'feed',
            'extraction_status' => 'pending',
        ]);

        try {
            (new ExtractArticleContent($article))->handle(app(ArticleContentExtractor::class));
            $this->fail('Extraction should rethrow a failed fetch so the queue can retry it.');
        } catch (\RuntimeException) {
            // The queue must receive the exception after failure state is persisted.
        }

        $article->refresh();
        $this->assertSame('<p>Feed excerpt</p>', $article->content);
        $this->assertSame('feed', $article->content_source);
        $this->assertSame('failed', $article->extraction_status);
    }

    /**
     * Verify that article extraction rejects private network destinations.
     */
    public function test_private_article_urls_are_not_requested(): void
    {
        Http::fake();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'private-one',
            'title' => 'Private article',
            'url' => 'http://127.0.0.1/admin',
            'content' => '<p>Feed excerpt</p>',
            'content_source' => 'feed',
            'extraction_status' => 'pending',
        ]);

        try {
            (new ExtractArticleContent($article))->handle(app(ArticleContentExtractor::class));
            $this->fail('Private article URLs must be rejected.');
        } catch (\InvalidArgumentException) {
            // The extractor must not request private network destinations.
        }

        Http::assertNothingSent();
        $this->assertDatabaseHas('articles', [
            'id' => $article->id,
            'extraction_status' => 'failed',
            'content_source' => 'feed',
        ]);
    }
}
