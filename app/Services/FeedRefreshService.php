<?php

namespace App\Services;

use App\Exceptions\FeedRefreshException;
use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use App\Models\Feed;
use Illuminate\Support\Facades\Http;

class FeedRefreshService
{
    /**
     * Create the feed refresh service.
     *
     * @param  OutboundUrlPolicy  $urlPolicy  The server-side URL safety policy.
     */
    public function __construct(private OutboundUrlPolicy $urlPolicy) {}

    public function refresh(?Feed $only = null): int
    {
        $feeds = $only ? collect([$only]) : Feed::query()->get();
        $articles = 0;

        foreach ($feeds as $feed) {
            try {
                $this->urlPolicy->assertAllowed($feed->xml_url);
                $response = Http::withOptions($this->urlPolicy->requestOptions())
                    ->connectTimeout(10)
                    ->timeout(15)
                    ->get($feed->xml_url);

                if (! $response->successful()) {
                    throw new FeedRefreshException("HTTP {$response->status()} response from feed.");
                }

                $parsed = app(FeedParser::class)->parse($response->body());

                foreach ($parsed['items'] as $item) {
                    $article = Article::query()->firstOrNew([
                        'feed_id' => $feed->id,
                        'guid' => $item['guid'],
                    ]);
                    $wasExtracted = $article->exists && $article->content_source === 'extracted';
                    $article->fill($wasExtracted ? [...$item, 'content' => $article->content] : [
                        ...$item,
                        'content_source' => 'feed',
                        'extraction_status' => 'pending',
                        'extraction_error' => null,
                    ]);
                    $article->save();
                    $articles++;

                    if (! $wasExtracted) {
                        ExtractArticleContent::dispatch($article);
                    }
                }

                $feed->update([
                    'title' => $parsed['title'] ?: $feed->title,
                    'format' => $parsed['format'],
                    'health_status' => 'reachable',
                    'failure_count' => 0,
                    'last_error' => null,
                    'last_fetched_at' => now(),
                ]);
            } catch (\Throwable $exception) {
                $message = $this->errorMessage($feed, $exception);
                $this->markFailed($feed, $message);

                if ($only) {
                    throw new FeedRefreshException($message, previous: $exception);
                }
            }
        }

        return $articles;
    }

    private function markFailed(Feed $feed, string $message): void
    {
        $feed->increment('failure_count');
        $feed->update([
            'health_status' => 'error',
            'last_error' => $message,
            'last_fetched_at' => now(),
        ]);
    }

    /**
     * Turn an exception into a concise feed-facing error message.
     *
     * @param  Feed  $feed  The feed that could not be refreshed.
     * @param  \Throwable  $exception  The refresh failure.
     * @return string The persisted error message.
     */
    private function errorMessage(Feed $feed, \Throwable $exception): string
    {
        if ($exception instanceof FeedRefreshException) {
            return $exception->getMessage();
        }

        return "Unable to fetch {$feed->xml_url}: {$exception->getMessage()}";
    }
}
