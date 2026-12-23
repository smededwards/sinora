<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractArticleContent;
use App\Jobs\RefreshFeed;
use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\Feed;
use App\Models\Tag;
use App\Services\OutboundUrlPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SinoraApiController extends Controller
{
    /**
     * Create the Sinora API controller.
     *
     * @param  OutboundUrlPolicy  $urlPolicy  The server-side URL safety policy.
     */
    public function __construct(private OutboundUrlPolicy $urlPolicy) {}

    /**
     * Return the user's feeds ordered for sidebar display.
     */
    public function feeds(): JsonResponse
    {
        return response()->json(Feed::query()->where('subscribed', true)->with('tags')->orderBy('title')->get());
    }

    /**
     * Return feed and tag navigation data with the user's unread counts.
     *
     * @param  Request  $request  The authenticated navigation request.
     */
    public function navigation(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $feeds = Feed::query()
            ->where('subscribed', true)
            ->with('tags')
            ->withCount(['articles as unread_count' => function (Builder $query) use ($userId): void {
                $this->applyUnreadArticleScope($query, $userId);
            }])
            ->orderBy('title')
            ->get();
        $tagUnreadCounts = DB::table('feed_tag')
            ->join('feeds', 'feeds.id', '=', 'feed_tag.feed_id')
            ->join('articles', 'articles.feed_id', '=', 'feeds.id')
            ->leftJoin('article_states', function ($join) use ($userId): void {
                $join->on('article_states.article_id', '=', 'articles.id')
                    ->where('article_states.user_id', $userId);
            })
            ->where('feeds.subscribed', true)
            ->where(function ($query): void {
                $query->whereNull('article_states.id')->orWhere('article_states.is_read', false);
            })
            ->select('feed_tag.tag_id')
            ->selectRaw('count(distinct articles.id) as unread_count')
            ->groupBy('feed_tag.tag_id')
            ->pluck('unread_count', 'tag_id');
        $tags = Tag::query()
            ->whereHas('feeds', fn ($query) => $query->where('subscribed', true))
            ->orderBy('name')
            ->get()
            ->map(function (Tag $tag) use ($tagUnreadCounts): Tag {
                $tag->setAttribute('unread_count', (int) ($tagUnreadCounts[$tag->id] ?? 0));

                return $tag;
            });

        return response()->json(['feeds' => $feeds, 'tags' => $tags->values()]);
    }

    /**
     * Add a feed, attach an optional existing tag, and queue its first refresh.
     *
     * @param  Request  $request  The authenticated feed creation request.
     */
    public function addFeed(Request $request): JsonResponse
    {
        $data = $request->validate([
            'xml_url' => ['required', 'url', 'max:768'],
            'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'tag_name' => ['nullable', 'string', 'max:100'],
        ]);

        if (isset($data['tag_id'], $data['tag_name'])) {
            throw ValidationException::withMessages(['tag_name' => 'Choose an existing tag or enter a new tag name.']);
        }
        if (isset($data['tag_name']) && trim($data['tag_name']) === '') {
            throw ValidationException::withMessages(['tag_name' => 'Enter a tag name.']);
        }

        try {
            $this->urlPolicy->assertAllowed($data['xml_url']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['xml_url' => $exception->getMessage()]);
        }

        $feed = DB::transaction(function () use ($data): Feed {
            $host = parse_url($data['xml_url'], PHP_URL_HOST);
            $feed = Feed::firstOrCreate(
                ['xml_url' => $data['xml_url']],
                [
                    'title' => is_string($host) && $host !== '' ? $host : $data['xml_url'],
                    'health_status' => 'pending',
                ],
            );

            $tag = isset($data['tag_id'])
                ? Tag::query()->findOrFail($data['tag_id'])
                : (isset($data['tag_name']) ? Tag::firstOrCreate(['name' => trim($data['tag_name'])]) : null);
            if (! $feed->subscribed) {
                $feed->update([
                    'subscribed' => true,
                    'health_status' => 'pending',
                    'last_error' => null,
                ]);
            }
            if ($tag instanceof Tag) {
                $feed->tags()->syncWithoutDetaching([$tag->id]);
            }

            return $feed;
        });
        $shouldQueue = $feed->wasRecentlyCreated || $feed->wasChanged('subscribed');

        if ($shouldQueue) {
            RefreshFeed::dispatch($feed);
        }

        return response()->json([
            'feed' => $feed->load('tags'),
            'queued' => $shouldQueue ? 1 : 0,
        ], $shouldQueue ? 202 : 200);
    }

    /**
     * Queue a refresh for one feed and reset its visible failure state.
     *
     * @param  Feed  $feed  The feed to retry.
     */
    public function refreshFeed(Feed $feed): JsonResponse
    {
        if (! $feed->subscribed) {
            return response()->json(['message' => 'Feed is unsubscribed.'], 422);
        }

        $feed->update([
            'health_status' => 'pending',
            'last_error' => null,
        ]);
        RefreshFeed::dispatch($feed);

        return response()->json(['queued' => 1, 'feed_id' => $feed->id], 202);
    }

    /**
     * Unsubscribe from a feed while preserving its articles and history.
     *
     * @param  Feed  $feed  The feed to unsubscribe.
     */
    public function unsubscribeFeed(Feed $feed): JsonResponse
    {
        $feed->update(['subscribed' => false]);

        return response()->json([
            'feed_id' => $feed->id,
            'subscribed' => false,
        ]);
    }

    /**
     * Return recent refresh attempts for one feed.
     *
     * @param  Feed  $feed  The feed whose refresh history is requested.
     */
    public function feedRefreshHistory(Feed $feed): JsonResponse
    {
        return response()->json($feed->refreshes()
            ->latest('created_at')
            ->limit(10)
            ->get());
    }

    /**
     * Mark every article in a feed for offline reading.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Feed  $feed  The feed whose articles should be downloaded.
     */
    public function downloadFeed(Request $request, Feed $feed): JsonResponse
    {
        return $this->downloadPage($request, Article::query()
            ->where('feed_id', $feed->id)
        );
    }

    /**
     * Mark every article in a tag's feeds for offline reading.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Tag  $tag  The tag whose feed articles should be downloaded.
     */
    public function downloadTag(Request $request, Tag $tag): JsonResponse
    {
        return $this->downloadPage($request, Article::query()
            ->whereHas('feed', fn ($query) => $query->where('subscribed', true)->whereHas('tags', fn ($tagQuery) => $tagQuery->whereKey($tag->id)))
        );
    }

    /**
     * Rename an existing feed tag.
     *
     * @param  Request  $request  The authenticated tag update request.
     * @param  Tag  $tag  The tag to rename.
     */
    public function renameTag(Request $request, Tag $tag): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $name = trim($data['name']);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Enter a tag name.']);
        }
        if (Tag::query()->where('name', $name)->where('id', '!=', $tag->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'That tag already exists.']);
        }

        $tag->update(['name' => $name]);

        return response()->json(['tag' => $tag]);
    }

    /**
     * Delete a tag without deleting its feeds or articles.
     *
     * @param  Tag  $tag  The tag to remove.
     */
    public function deleteTag(Tag $tag): JsonResponse
    {
        $tag->delete();

        return response()->json(['tag_id' => $tag->id]);
    }

    /**
     * Return the user's article queue, optionally narrowed by reading state.
     *
     * @param  Request  $request  The authenticated article query request.
     */
    public function articles(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->value());
        $feedId = $request->integer('feed_id');
        $tagId = $request->integer('tag_id');
        $filter = $request->string('filter')->value();

        $articles = Article::query()
            ->with(['feed:id,title', 'states' => fn ($query) => $query->where('user_id', $request->user()->id)])
            ->when($feedId > 0, fn ($query) => $query->where('feed_id', $feedId))
            ->when($tagId > 0, fn ($query) => $query->whereHas('feed', fn ($feedQuery) => $feedQuery
                ->where('subscribed', true)
                ->whereHas('tags', fn ($tagQuery) => $tagQuery->whereKey($tagId))))
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($articleQuery) use ($like): void {
                    $articleQuery
                        ->where('title', 'like', $like)
                        ->orWhere('author', 'like', $like)
                        ->orWhere('content', 'like', $like)
                        ->orWhereHas('feed', fn ($feedQuery) => $feedQuery->where('title', 'like', $like));
                });
            })
            ->when(in_array($filter, ['saved', 'downloads', 'read', 'unread'], true), function ($query) use ($request, $filter): void {
                if ($filter === 'unread') {
                    $query->where(function ($articleQuery) use ($request): void {
                        $articleQuery
                            ->whereDoesntHave('states', fn ($stateQuery) => $stateQuery->where('user_id', $request->user()->id))
                            ->orWhereHas('states', fn ($stateQuery) => $stateQuery
                                ->where('user_id', $request->user()->id)
                                ->where('is_read', false));
                    });

                    return;
                }

                $query->whereHas('states', function ($stateQuery) use ($request, $filter): void {
                    $stateQuery->where('user_id', $request->user()->id);

                    if ($filter === 'saved') {
                        $stateQuery->where('is_saved', true);
                    } elseif ($filter === 'downloads') {
                        $stateQuery->whereNotNull('downloaded_at');
                    } else {
                        $stateQuery->where('is_read', true);
                    }
                });
            })
            ->when($feedId === 0 && $tagId === 0 && ! in_array($filter, ['saved', 'downloads', 'read', 'unread'], true), function ($query): void {
                $query->where(function ($articleQuery): void {
                    $articleQuery->whereNull('url')
                        ->orWhere('url', '')
                        ->orWhereIn('id', Article::query()
                            ->selectRaw('MIN(id)')
                            ->whereNotNull('url')
                            ->where('url', '<>', '')
                            ->groupBy('url'));
                });
            })
            ->latest('published_at')
            ->limit(min($request->integer('limit', 50), 100))
            ->get()
            ->map(function (Article $article): array {
                $state = $article->states->first();

                return array_merge($article->makeHidden(['states', 'content'])->toArray(), [
                    'is_read' => $state instanceof ArticleState && $state->is_read,
                    'is_saved' => $state instanceof ArticleState && $state->is_saved,
                    'downloaded_at' => $state instanceof ArticleState ? $state->downloaded_at : null,
                ]);
            });

        return response()->json($articles);
    }

    /**
     * Return queue counts for the authenticated reader navigation.
     *
     * @param  Request  $request  The authenticated count request.
     */
    public function articleCounts(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $articles = Article::query();

        return response()->json([
            'latest' => (clone $articles)->count(),
            'unread' => (clone $articles)->where(function ($query) use ($userId): void {
                $query
                    ->whereDoesntHave('states', fn ($stateQuery) => $stateQuery->where('user_id', $userId))
                    ->orWhereHas('states', fn ($stateQuery) => $stateQuery
                        ->where('user_id', $userId)
                        ->where('is_read', false));
            })->count(),
            'saved' => (clone $articles)->whereHas('states', fn ($query) => $query
                ->where('user_id', $userId)
                ->where('is_saved', true))->count(),
            'downloads' => (clone $articles)->whereHas('states', fn ($query) => $query
                ->where('user_id', $userId)
                ->whereNotNull('downloaded_at'))->count(),
        ]);
    }

    /**
     * Apply the user's unread definition to an article query.
     *
     * @param  Builder  $query  The article query to constrain.
     * @param  int  $userId  The authenticated user identifier.
     */
    private function applyUnreadArticleScope(Builder $query, int $userId): void
    {
        $query->where(function (Builder $articleQuery) use ($userId): void {
            $articleQuery
                ->whereDoesntHave('states', fn ($stateQuery) => $stateQuery->where('user_id', $userId))
                ->orWhereHas('states', fn ($stateQuery) => $stateQuery
                    ->where('user_id', $userId)
                    ->where('is_read', false));
        });
    }

    /**
     * Mark every article from an active feed as read for the authenticated user.
     *
     * @param  Request  $request  The authenticated reader request.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $timestamp = now();
        $articleIds = Article::query()
            ->whereHas('feed', fn ($query) => $query->where('subscribed', true))
            ->pluck('id');

        if ($articleIds->isNotEmpty()) {
            ArticleState::upsert(
                $articleIds->map(fn (int $articleId): array => [
                    'user_id' => $request->user()->id,
                    'article_id' => $articleId,
                    'is_read' => true,
                    'client_updated_at' => $timestamp,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all(),
                ['user_id', 'article_id'],
                ['is_read', 'client_updated_at', 'updated_at'],
            );
        }

        return response()->json(['updated' => $articleIds->count()]);
    }

    /**
     * Apply one reading action to a bounded set of articles.
     *
     * @param  Request  $request  The authenticated bulk action request.
     */
    public function bulkAction(Request $request): JsonResponse
    {
        $data = $request->validate([
            'article_ids' => ['required', 'array', 'min:1', 'max:100'],
            'article_ids.*' => ['integer', 'distinct', 'exists:articles,id'],
            'action' => ['required', 'string', 'in:mark_read,mark_unread,save,unsave,download,remove_download'],
        ]);
        $timestamp = now();
        $articleIds = array_map('intval', $data['article_ids']);
        $action = $data['action'];

        if (in_array($action, ['mark_read', 'mark_unread', 'save', 'unsave', 'download'], true)) {
            $state = match ($action) {
                'mark_read' => ['is_read' => true],
                'mark_unread' => ['is_read' => false],
                'save' => ['is_saved' => true],
                'unsave' => ['is_saved' => false],
                'download' => ['downloaded_at' => $timestamp],
            };
            $rows = array_map(fn (int $articleId): array => [
                'user_id' => $request->user()->id,
                'article_id' => $articleId,
                ...$state,
                'client_updated_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ], $articleIds);
            $columns = array_keys($state);
            ArticleState::upsert($rows, ['user_id', 'article_id'], [...$columns, 'client_updated_at', 'updated_at']);
        } else {
            ArticleState::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('article_id', $articleIds)
                ->update(['downloaded_at' => null, 'client_updated_at' => $timestamp]);
        }

        return response()->json(['updated' => count($articleIds), 'article_ids' => $articleIds]);
    }

    /**
     * Return one article with its authenticated user's reading state.
     *
     * @param  Request  $request  The authenticated article request.
     * @param  Article  $article  The article to open.
     */
    public function article(Request $request, Article $article): JsonResponse
    {
        $article->load([
            'feed:id,title',
            'states' => fn ($query) => $query->where('user_id', $request->user()->id),
        ]);

        return response()->json($this->articlePayload($article));
    }

    /**
     * Queue canonical content extraction for one article.
     *
     * @param  Article  $article  The article whose source page should be retried.
     */
    public function extract(Article $article): JsonResponse
    {
        $article->update([
            'extraction_status' => 'pending',
            'extraction_error' => null,
        ]);
        ExtractArticleContent::dispatch($article);

        return response()->json([
            'article_id' => $article->id,
            'extraction_status' => 'pending',
        ], 202);
    }

    /**
     * Queue refresh jobs for all configured feeds.
     */
    public function refresh(): JsonResponse
    {
        $queued = 0;
        Feed::query()->where('subscribed', true)->each(function (Feed $feed) use (&$queued): void {
            $feed->update([
                'health_status' => 'pending',
                'last_error' => null,
            ]);
            RefreshFeed::dispatch($feed);
            $queued++;
        });

        return response()->json(['queued' => $queued], 202);
    }

    /**
     * Queue a URL capture for the authenticated user.
     *
     * @param  Request  $request  The capture request containing the URL.
     */
    public function capture(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2000'],
            'title' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->urlPolicy->assertAllowed($data['url']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        $capture = Capture::updateOrCreate(
            ['user_id' => $request->user()->id, 'url_hash' => hash('sha256', $data['url'])],
            ['url' => $data['url'], 'title' => $data['title'] ?? null, 'status' => 'queued'],
        );

        return response()->json(['capture' => $capture], $capture->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Update the authenticated user's read and saved state for an article.
     *
     * @param  Request  $request  The state mutation request.
     * @param  Article  $article  The article whose state should change.
     */
    public function state(Request $request, Article $article): JsonResponse
    {
        $data = $request->validate([
            'is_read' => ['sometimes', 'boolean'],
            'is_saved' => ['sometimes', 'boolean'],
        ]);

        $state = ArticleState::updateOrCreate(
            ['user_id' => $request->user()->id, 'article_id' => $article->id],
            $data + ['client_updated_at' => now()],
        );

        return response()->json(['article_id' => $article->id, 'state' => $state]);
    }

    /**
     * Mark an article for offline reading for the authenticated user.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Article  $article  The article to download.
     */
    public function download(Request $request, Article $article): JsonResponse
    {
        $state = ArticleState::updateOrCreate(
            ['user_id' => $request->user()->id, 'article_id' => $article->id],
            ['downloaded_at' => now(), 'client_updated_at' => now()],
        );

        return response()->json([
            'article' => $article->load('feed:id,title'),
            'downloaded_at' => $state->downloaded_at,
        ]);
    }

    /**
     * Remove an article from the authenticated user's offline download set.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Article  $article  The article to remove.
     */
    public function removeDownload(Request $request, Article $article): JsonResponse
    {
        ArticleState::query()
            ->where('user_id', $request->user()->id)
            ->where('article_id', $article->id)
            ->update(['downloaded_at' => null, 'client_updated_at' => now()]);

        return response()->json(['article_id' => $article->id, 'downloaded_at' => null]);
    }

    /**
     * Return all articles marked for offline reading by the authenticated user.
     *
     * @param  Request  $request  The authenticated downloads request.
     */
    public function downloads(Request $request): JsonResponse
    {
        $page = Article::query()
            ->whereHas('states', fn ($query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNotNull('downloaded_at'))
            ->with('feed:id,title')
            ->orderByDesc('id')
            ->cursorPaginate($this->downloadLimit($request), ['*'], 'cursor');

        return response()->json([
            'articles' => $page->items(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * Convert an article and its user-specific state to an API payload.
     *
     * @return array<string, mixed> The article payload for the authenticated user.
     */
    private function articlePayload(Article $article): array
    {
        $state = $article->states->first();

        return array_merge($article->makeHidden('states')->toArray(), [
            'is_read' => $state instanceof ArticleState && $state->is_read,
            'is_saved' => $state instanceof ArticleState && $state->is_saved,
            'downloaded_at' => $state instanceof ArticleState ? $state->downloaded_at : null,
        ]);
    }

    /**
     * Return one bounded download page for a feed or tag query.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Builder<Article>  $query  The article collection query.
     */
    private function downloadPage(Request $request, Builder $query): JsonResponse
    {
        $page = $query
            ->with('feed:id,title')
            ->orderByDesc('id')
            ->cursorPaginate($this->downloadLimit($request), ['*'], 'cursor');

        return $this->downloadArticles($request, $page->getCollection(), $page->nextCursor()?->encode());
    }

    /**
     * Persist downloaded state for one bounded page and return its local-store payloads.
     *
     * @param  Request  $request  The authenticated download request.
     * @param  Collection<int, Article>  $articles  Articles to mark for offline reading.
     * @param  string|null  $nextCursor  Cursor for the next download page.
     */
    private function downloadArticles(Request $request, Collection $articles, ?string $nextCursor): JsonResponse
    {
        if ($articles->isEmpty()) {
            return response()->json(['downloaded' => 0, 'articles' => [], 'next_cursor' => null]);
        }

        $timestamp = now();
        ArticleState::upsert(
            $articles->map(fn (Article $article): array => [
                'user_id' => $request->user()->id,
                'article_id' => $article->id,
                'downloaded_at' => $timestamp,
                'client_updated_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all(),
            ['user_id', 'article_id'],
            ['downloaded_at', 'client_updated_at', 'updated_at'],
        );

        return response()->json([
            'downloaded' => $articles->count(),
            'articles' => $articles->values()->all(),
            'next_cursor' => $nextCursor,
        ]);
    }

    /**
     * Return the bounded page size used by offline download endpoints.
     *
     * @param  Request  $request  The request containing an optional page size.
     */
    private function downloadLimit(Request $request): int
    {
        return min(max($request->integer('limit', 100), 1), 100);
    }
}
