<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\Feed;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SyncApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify that a client mutation is applied once and acknowledged thereafter.
     */
    public function test_sync_push_applies_article_state_once(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'sync-one',
            'title' => 'Sync article',
            'url' => 'https://example.test/sync-one',
        ]);
        $payload = [
            'mutations' => [[
                'id' => 'mutation-one',
                'type' => 'article_state',
                'payload' => [
                    'article_id' => $article->id,
                    'is_read' => true,
                    'is_saved' => true,
                    'client_updated_at' => '2026-11-30T10:00:00Z',
                ],
            ]],
        ];

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/sync/push', $payload)
            ->assertOk()
            ->assertJson(['accepted' => ['mutation-one'], 'ignored' => []]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/sync/push', $payload)
            ->assertOk()
            ->assertJson(['accepted' => [], 'ignored' => ['mutation-one']]);

        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $article->id,
            'is_read' => true,
            'is_saved' => true,
        ]);
        $this->assertDatabaseCount('sync_mutations', 1);
    }

    /**
     * Verify that an older offline mutation cannot overwrite newer article state.
     */
    public function test_sync_push_uses_last_write_wins_for_article_state(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'last-write-wins',
            'title' => 'Conflict article',
            'url' => 'https://example.test/last-write-wins',
        ]);
        $newer = '2026-11-30T11:00:00Z';
        $older = '2026-11-30T10:00:00Z';

        $this->actingAs($user, 'sanctum')->postJson('/api/sync/push', [
            'mutations' => [[
                'id' => 'newer-state',
                'type' => 'article_state',
                'payload' => ['article_id' => $article->id, 'is_read' => true, 'client_updated_at' => $newer],
            ]],
        ])->assertOk()->assertJson(['accepted' => ['newer-state']]);

        $this->actingAs($user, 'sanctum')->postJson('/api/sync/push', [
            'mutations' => [[
                'id' => 'older-state',
                'type' => 'article_state',
                'payload' => ['article_id' => $article->id, 'is_read' => false, 'client_updated_at' => $older],
            ]],
        ])->assertOk()->assertJson(['accepted' => ['older-state']]);

        $state = ArticleState::query()->where('user_id', $user->id)->where('article_id', $article->id)->firstOrFail();
        $this->assertTrue($state->is_read);
        $this->assertTrue(Carbon::parse($newer)->equalTo($state->client_updated_at));
    }

    /**
     * Verify that a capture mutation uses the existing duplicate-safe capture record.
     */
    public function test_sync_push_creates_a_capture(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/sync/push', [
                'mutations' => [[
                    'id' => 'capture-one',
                    'type' => 'capture',
                    'payload' => ['url' => 'https://example.test/captured', 'title' => 'Captured story'],
                ]],
            ])
            ->assertOk()
            ->assertJson(['accepted' => ['capture-one'], 'ignored' => []]);

        $this->assertDatabaseHas('captures', [
            'user_id' => $user->id,
            'url' => 'https://example.test/captured',
            'title' => 'Captured story',
            'status' => 'queued',
        ]);
    }

    /**
     * Verify that pull returns the authenticated user's changed state and captures.
     */
    public function test_sync_pull_returns_changed_user_state_and_cursor(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'pull-one',
            'title' => 'Pull article',
            'url' => 'https://example.test/pull-one',
        ]);
        ArticleState::create(['user_id' => $user->id, 'article_id' => $article->id, 'is_read' => true]);
        Capture::create([
            'user_id' => $user->id,
            'url' => 'https://example.test/pull-capture',
            'url_hash' => hash('sha256', 'https://example.test/pull-capture'),
            'title' => 'Pull capture',
            'status' => 'queued',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/sync/pull')
            ->assertOk()
            ->assertJsonStructure([
                'cursor',
                'article_states' => [['article_id', 'is_read', 'is_saved', 'downloaded_at', 'client_updated_at', 'updated_at']],
                'captures' => [['url', 'title', 'status', 'updated_at']],
            ])
            ->assertJsonPath('article_states.0.article_id', $article->id)
            ->assertJsonPath('article_states.0.is_read', true)
            ->assertJsonPath('captures.0.url', 'https://example.test/pull-capture');
    }
}
