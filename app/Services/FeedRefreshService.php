<?php

namespace App\Services;

use App\Exceptions\FeedRefreshException;
use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use App\Models\Feed;
use Illuminate\Http\Client\ConnectionException;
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
        $feeds = $only
            ? ($only->subscribed ? collect([$only]) : collect())
            : Feed::query()->where('subscribed', true)->get();
        $articles = 0;

        foreach ($feeds as $feed) {
            $feedArticles = 0;
            $refresh = $feed->refreshes()->create([
                'status' => 'running',
                'started_at' => now(),
            ]);

            try {
                $response = Http::withOptions($this->urlPolicy->requestOptions($feed->xml_url))
                    ->connectTimeout(10)
                    ->timeout(15)
                    ->get($feed->xml_url);

                if (! $response->successful()) {
                    $status = $response->status();
                    throw new FeedRefreshException(
                        "HTTP {$status} response from feed.",
                        retryable: $this->isRetryableStatus($status),
                    );
                }

                $parsed = app(FeedParser::class)->parse($this->urlPolicy->readBody($response));

                foreach ($parsed['items'] as $item) {
                    $article = Article::query()->firstOrNew([
                        'feed_id' => $feed->id,
                        'guid' => $item['guid'],
                    ]);
                    if (! $article->exists) {
                        $article = Article::query()->firstOrNew([
                            'feed_id' => $feed->id,
                            'url' => $item['url'],
                        ]);
                    }
                    $wasExtracted = $article->exists && $article->content_source === 'extracted';
                    $article->fill($wasExtracted ? [...$item, 'content' => $article->content] : [
                        ...$item,
                        'content_source' => 'feed',
                        'extraction_status' => 'pending',
                        'extraction_error' => null,
                    ]);
                    $article->save();
                    $articles++;
                    $feedArticles++;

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
                $refresh->update([
                    'status' => 'succeeded',
                    'articles_count' => $feedArticles,
                    'completed_at' => now(),
                ]);
            } catch (\Throwable $exception) {
                $failure = $exception instanceof FeedRefreshException
                    ? $exception
                    : new FeedRefreshException(
                        $this->errorMessage($feed, $exception),
                        retryable: $exception instanceof ConnectionException,
                        previous: $exception,
                    );
                $this->markFailed($feed, $failure->getMessage());
                $refresh->update([
                    'status' => 'failed',
                    'error' => $failure->getMessage(),
                    'retryable' => $failure->retryable,
                    'completed_at' => now(),
                ]);

                if ($only) {
                    throw $failure;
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
     * Determine whether an HTTP response is likely to recover on retry.
     *
     * @param  int  $status  The HTTP response status.
     */
    private function isRetryableStatus(int $status): bool
    {
        return $status === 408 || $status === 425 || $status === 429 || $status >= 500;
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
