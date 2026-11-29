<?php

namespace App\Services;

use App\Jobs\ExtractArticleContent;
use App\Models\Article;
use App\Models\Feed;
use Illuminate\Support\Facades\Http;

class FeedRefreshService
{
    public function refresh(?Feed $only = null): int
    {
        $feeds = $only ? collect([$only]) : Feed::query()->get();
        $articles = 0;

        foreach ($feeds as $feed) {
            try {
                $response = Http::timeout(15)->get($feed->xml_url);

                if (! $response->successful()) {
                    $this->markFailed($feed, "HTTP {$response->status()}");

                    continue;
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
                $this->markFailed($feed, $exception->getMessage());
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
}
