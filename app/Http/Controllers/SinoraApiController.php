<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\Feed;
use App\Services\FeedRefreshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SinoraApiController extends Controller
{
    public function feeds(): JsonResponse
    {
        return response()->json(Feed::query()->with('tags')->orderBy('title')->get());
    }

    public function articles(Request $request): JsonResponse
    {
        $articles = Article::query()
            ->with(['feed:id,title', 'states' => fn ($query) => $query->where('user_id', $request->user()->id)])
            ->when(in_array($request->string('filter')->value(), ['saved', 'downloads', 'read', 'unread'], true), function ($query) use ($request): void {
                $filter = $request->string('filter')->value();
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
            ->latest('published_at')
            ->limit(min($request->integer('limit', 50), 100))
            ->get()
            ->map(function (Article $article): array {
                $state = $article->states->first();

                return array_merge($article->makeHidden('states')->toArray(), [
                    'is_read' => $state instanceof ArticleState && $state->is_read,
                    'is_saved' => $state instanceof ArticleState && $state->is_saved,
                    'downloaded_at' => $state instanceof ArticleState ? $state->downloaded_at : null,
                ]);
            });

        return response()->json($articles);
    }

    public function article(Request $request, Article $article): JsonResponse
    {
        $article->load([
            'feed:id,title',
            'states' => fn ($query) => $query->where('user_id', $request->user()->id),
        ]);

        return response()->json($this->articlePayload($article));
    }

    public function refresh(FeedRefreshService $refresh): JsonResponse
    {
        return response()->json(['articles' => $refresh->refresh()]);
    }

    public function capture(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2000'],
            'title' => ['nullable', 'string', 'max:500'],
        ]);

        $capture = Capture::updateOrCreate(
            ['user_id' => $request->user()->id, 'url_hash' => hash('sha256', $data['url'])],
            ['url' => $data['url'], 'title' => $data['title'] ?? null, 'status' => 'queued'],
        );

        return response()->json(['capture' => $capture], $capture->wasRecentlyCreated ? 201 : 200);
    }

    public function state(Request $request, Article $article): JsonResponse
    {
        $data = $request->validate([
            'is_read' => ['sometimes', 'boolean'],
            'is_saved' => ['sometimes', 'boolean'],
        ]);

        $state = ArticleState::updateOrCreate(
            ['user_id' => $request->user()->id, 'article_id' => $article->id],
            $data,
        );

        return response()->json(['article_id' => $article->id, 'state' => $state]);
    }

    public function download(Request $request, Article $article): JsonResponse
    {
        $state = ArticleState::updateOrCreate(
            ['user_id' => $request->user()->id, 'article_id' => $article->id],
            ['downloaded_at' => now()],
        );

        return response()->json([
            'article' => $article->load('feed:id,title'),
            'downloaded_at' => $state->downloaded_at,
        ]);
    }

    public function downloads(Request $request): JsonResponse
    {
        $articles = Article::query()
            ->whereHas('states', fn ($query) => $query
                ->where('user_id', $request->user()->id)
                ->whereNotNull('downloaded_at'))
            ->with('feed:id,title')
            ->latest('published_at')
            ->get();

        return response()->json($articles);
    }

    /** @return array<string, mixed> */
    private function articlePayload(Article $article): array
    {
        $state = $article->states->first();

        return array_merge($article->makeHidden('states')->toArray(), [
            'is_read' => $state instanceof ArticleState && $state->is_read,
            'is_saved' => $state instanceof ArticleState && $state->is_saved,
            'downloaded_at' => $state instanceof ArticleState ? $state->downloaded_at : null,
        ]);
    }
}
