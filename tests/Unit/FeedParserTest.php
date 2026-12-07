<?php

namespace Tests\Unit;

use App\Services\FeedParser;
use PHPUnit\Framework\TestCase;

class FeedParserTest extends TestCase
{
    /**
     * Verify that malformed XML reports the parser's useful libxml reason.
     */
    public function test_it_reports_xml_parse_errors(): void
    {
        $this->expectExceptionMessage('Feed XML parse failed:');

        (new FeedParser)->parse('<rss><channel>');
    }

    public function test_it_parses_rss_items_and_media_images(): void
    {
        $result = (new FeedParser)->parse(<<<'XML'
            <rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/">
                <channel><title>Example</title><item>
                    <guid>one</guid><title>First article</title><link>https://example.test/one</link>
                    <description><![CDATA[Article content]]></description>
                    <media:content url="https://example.test/image.jpg" type="image/jpeg" />
                </item></channel>
            </rss>
            XML);

        $this->assertSame('rss', $result['format']);
        $this->assertSame('First article', $result['items'][0]['title']);
        $this->assertSame('https://example.test/image.jpg', $result['items'][0]['image_url']);
    }

    /**
     * Verify that RSS Dublin Core author values are retained.
     */
    public function test_it_parses_rss_namespace_authors(): void
    {
        $result = (new FeedParser)->parse(<<<'XML'
            <rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
                <dc:creator>Jane Reader</dc:creator>
            </item></channel></rss>
            XML);

        $this->assertSame('Jane Reader', $result['items'][0]['author']);
    }

    /**
     * Verify that overlong feed identifiers are reduced to stable database-safe values.
     */
    public function test_it_normalises_overlong_guids(): void
    {
        $guid = 'https://example.test/'.str_repeat('article-', 40);
        $result = (new FeedParser)->parse(<<<XML
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>{$guid}</guid><title>First article</title><link>https://example.test/one</link>
            </item></channel></rss>
            XML);

        $this->assertSame('sha256:'.hash('sha256', $guid), $result['items'][0]['guid']);
    }

    public function test_it_parses_atom_links(): void
    {
        $result = (new FeedParser)->parse(<<<'XML'
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>Example</title><entry><id>one</id><title>First</title>
                <link rel="alternate" href="https://example.test/one" /><summary>Summary</summary></entry>
            </feed>
            XML);

        $this->assertSame('atom', $result['format']);
        $this->assertSame('https://example.test/one', $result['items'][0]['url']);
    }

    /**
     * Verify that one malformed item date does not reject the feed.
     */
    public function test_it_ignores_an_invalid_item_date(): void
    {
        $result = (new FeedParser)->parse(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
                <pubDate>not-a-date</pubDate>
            </item></channel></rss>
            XML);

        $this->assertCount(1, $result['items']);
        $this->assertNull($result['items'][0]['published_at']);
    }

    /**
     * Verify that feeds with a UTF-8 marker or whitespace before the XML declaration parse.
     */
    public function test_it_accepts_leading_feed_whitespace(): void
    {
        $result = (new FeedParser)->parse("\xEF\xBB\xBF\n  <?xml version=\"1.0\"?><rss version=\"2.0\"><channel><title>Example</title><item><guid>one</guid><title>First</title><link>https://example.test/one</link></item></channel></rss>");

        $this->assertSame('First', $result['items'][0]['title']);
    }
}
