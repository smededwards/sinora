<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Feed;
use App\Models\User;
use App\Services\FeedRefreshService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReaderJourneyTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify the authenticated reader journey from login through offline sync.
     */
    public function test_reader_can_ingest_read_download_capture_and_sync_an_article(): void
    {
        Queue::fake();
        Http::fake([
            'https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example Feed</title><item>
                <guid>journey-one</guid><title>Journey article</title>
                <link>https://example.test/journey-one</link>
                <description>Feed-provided article content.</description>
            </item></channel></rss>
            XML),
        ]);
        $user = User::factory()->create(['email' => 'owner@example.test', 'password' => 'secret']);

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk();
        $token = $login->json('token');

        $this->withToken($token)
            ->postJson('/api/feeds', ['xml_url' => 'https://example.test/feed.xml'])
            ->assertAccepted();
        $feed = Feed::query()->where('xml_url', 'https://example.test/feed.xml')->firstOrFail();
        app(FeedRefreshService::class)->refresh($feed);
        $article = Article::query()->where('guid', 'journey-one')->firstOrFail();

        $this->withToken($token)
            ->getJson('/api/articles')
            ->assertOk()
            ->assertJsonPath('0.id', $article->id)
            ->assertJsonPath('0.title', 'Journey article');
        $this->withToken($token)
            ->patchJson("/api/articles/{$article->id}/state", ['is_read' => true, 'is_saved' => true])
            ->assertOk()
            ->assertJsonPath('state.is_read', true);
        $this->withToken($token)
            ->postJson("/api/articles/{$article->id}/download")
            ->assertOk()
            ->assertJsonPath('article.id', $article->id);
        $this->withToken($token)
            ->getJson('/api/downloads')
            ->assertOk()
            ->assertJsonPath('articles.0.id', $article->id);
        $this->withToken($token)
            ->postJson('/api/captures', ['url' => 'https://example.test/captured', 'title' => 'Captured story'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/sync/push', [
                'mutations' => [[
                    'id' => 'journey-capture',
                    'type' => 'capture',
                    'payload' => ['url' => 'https://example.test/reconnected', 'title' => 'Reconnected story'],
                ]],
            ])
            ->assertOk()
            ->assertJson(['accepted' => ['journey-capture'], 'ignored' => []]);
        $this->withToken($token)
            ->getJson('/api/sync/pull')
            ->assertOk()
            ->assertJsonPath('captures.0.status', 'queued');
    }
}
