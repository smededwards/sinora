<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\Feed;
use App\Models\SyncMutation;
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
     * Verify that offline capture mutations cannot store private destinations.
     */
    public function test_sync_push_rejects_private_capture_urls(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/sync/push', [
                'mutations' => [[
                    'id' => 'private-capture',
                    'type' => 'capture',
                    'payload' => ['url' => 'http://127.0.0.1/story'],
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mutations');

        $this->assertDatabaseCount('captures', 0);
        $this->assertDatabaseCount('sync_mutations', 0);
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

    /**
     * Verify that an offline article state mutation reconciles after reconnecting.
     */
    public function test_offline_article_state_reconciles_after_reconnect(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'offline-reconnect',
            'title' => 'Offline reconnect article',
            'url' => 'https://example.test/offline-reconnect',
        ]);

        try {
            Carbon::setTestNow('2026-11-30 13:00:00');
            $initialPull = $this->actingAs($user, 'sanctum')
                ->getJson('/api/sync/pull')
                ->assertOk();
        } finally {
            Carbon::setTestNow();
        }
        $cursor = $initialPull->json('cursor');
        Carbon::setTestNow('2026-11-30 13:01:00');
        $mutation = [
            'id' => 'offline-reconnect-state',
            'type' => 'article_state',
            'payload' => [
                'article_id' => $article->id,
                'is_read' => true,
                'client_updated_at' => '2026-11-30T13:00:00Z',
            ],
        ];

        try {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/sync/push', ['mutations' => [$mutation]])
                ->assertOk()
                ->assertJson(['accepted' => ['offline-reconnect-state'], 'ignored' => []]);

            $this->assertDatabaseHas('article_states', [
                'user_id' => $user->id,
                'article_id' => $article->id,
                'is_read' => true,
            ]);

            $this->actingAs($user, 'sanctum')
                ->getJson('/api/sync/pull?cursor='.urlencode($cursor))
                ->assertOk()
                ->assertJsonCount(1, 'article_states')
                ->assertJsonPath('article_states.0.article_id', $article->id)
                ->assertJsonPath('article_states.0.is_read', true);

            $this->actingAs($user, 'sanctum')
                ->postJson('/api/sync/push', ['mutations' => [$mutation]])
                ->assertOk()
                ->assertJson(['accepted' => [], 'ignored' => ['offline-reconnect-state']]);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Verify that writes after a pull watermark are returned by the next pull.
     */
    public function test_sync_pull_uses_a_stable_watermark(): void
    {
        Carbon::setTestNow('2026-11-30 12:00:00');
        try {
            $user = User::factory()->create();
            $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
            $firstArticle = Article::create([
                'feed_id' => $feed->id,
                'guid' => 'watermark-first',
                'title' => 'First article',
                'url' => 'https://example.test/watermark-first',
            ]);
            $secondArticle = Article::create([
                'feed_id' => $feed->id,
                'guid' => 'watermark-second',
                'title' => 'Second article',
                'url' => 'https://example.test/watermark-second',
            ]);
            $firstState = ArticleState::create([
                'user_id' => $user->id,
                'article_id' => $firstArticle->id,
                'is_read' => true,
            ]);
            $firstState->timestamps = false;
            $firstState->forceFill([
                'created_at' => Carbon::parse('2026-11-30 11:59:00'),
                'updated_at' => Carbon::parse('2026-11-30 11:59:00'),
            ])->save();
            $secondState = ArticleState::create([
                'user_id' => $user->id,
                'article_id' => $secondArticle->id,
                'is_saved' => true,
            ]);
            $secondState->timestamps = false;
            $secondState->forceFill([
                'created_at' => Carbon::parse('2026-11-30 12:00:30'),
                'updated_at' => Carbon::parse('2026-11-30 12:00:30'),
            ])->save();

            $firstPull = $this->actingAs($user, 'sanctum')->getJson('/api/sync/pull')->assertOk();
            $cursor = $firstPull->json('cursor');
            $firstPull->assertJsonCount(1, 'article_states')
                ->assertJsonPath('article_states.0.article_id', $firstArticle->id);

            Carbon::setTestNow('2026-11-30 12:01:00');
            $this->actingAs($user, 'sanctum')
                ->getJson('/api/sync/pull?cursor='.urlencode($cursor))
                ->assertOk()
                ->assertJsonCount(1, 'article_states')
                ->assertJsonPath('article_states.0.article_id', $secondArticle->id);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Verify that acknowledged mutations outside the replay window are removed.
     */
    public function test_sync_mutation_pruning_removes_expired_records(): void
    {
        $user = User::factory()->create();
        $old = now()->subDays(31);
        SyncMutation::create([
            'user_id' => $user->id,
            'mutation_id' => 'expired-mutation',
            'type' => 'capture',
            'payload' => ['url' => 'https://example.test/expired'],
            'applied_at' => $old,
            'created_at' => $old,
            'updated_at' => $old,
        ]);
        SyncMutation::create([
            'user_id' => $user->id,
            'mutation_id' => 'current-mutation',
            'type' => 'capture',
            'payload' => ['url' => 'https://example.test/current'],
            'applied_at' => now(),
        ]);

        $this->artisan('sinora:prune-sync-mutations')->assertSuccessful();

        $this->assertDatabaseMissing('sync_mutations', ['mutation_id' => 'expired-mutation']);
        $this->assertDatabaseHas('sync_mutations', ['mutation_id' => 'current-mutation']);
    }
}
