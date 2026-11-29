<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\Feed;
use App\Models\User;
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
                'payload' => ['article_id' => $article->id, 'is_read' => true, 'is_saved' => true],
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
                'article_states' => [['article_id', 'is_read', 'is_saved', 'downloaded_at', 'updated_at']],
                'captures' => [['url', 'title', 'status', 'updated_at']],
            ])
            ->assertJsonPath('article_states.0.article_id', $article->id)
            ->assertJsonPath('article_states.0.is_read', true)
            ->assertJsonPath('captures.0.url', 'https://example.test/pull-capture');
    }
}
