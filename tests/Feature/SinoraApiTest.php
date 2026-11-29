<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Feed;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SinoraApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unauthenticated_article_requests_are_rejected(): void
    {
        $this->getJson('/api/articles')->assertUnauthorized();
    }

    public function test_valid_login_returns_a_personal_access_token(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test', 'password' => 'secret']);

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret']);

        $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'sinora-client']);
    }

    public function test_authenticated_state_updates_are_persisted(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'one',
            'title' => 'First article',
            'url' => 'https://example.test/one',
        ]);

        $response = $this->actingAs($user, 'sanctum')->patchJson("/api/articles/{$article->id}/state", [
            'is_read' => true,
            'is_saved' => true,
        ]);

        $response->assertOk()->assertJsonPath('state.is_read', true);
        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $article->id,
            'is_read' => true,
            'is_saved' => true,
        ]);
    }

    public function test_refresh_stores_articles_from_a_feed(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
            </item></channel></rss>
            XML)]);
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        $this->actingAs($user, 'sanctum')->postJson('/api/refresh')->assertOk()->assertJsonPath('articles', 1);

        $this->assertDatabaseHas('articles', ['feed_id' => $feed->id, 'guid' => 'one']);
        $this->assertDatabaseHas('feeds', ['id' => $feed->id, 'health_status' => 'reachable']);
    }

    public function test_capture_is_created_once_for_a_user_and_url(): void
    {
        $user = User::factory()->create();
        $payload = ['url' => 'https://example.test/story', 'title' => 'A story'];

        $this->actingAs($user, 'sanctum')->postJson('/api/captures', $payload)->assertCreated();
        $this->actingAs($user, 'sanctum')->postJson('/api/captures', $payload)->assertOk();

        $this->assertDatabaseCount('captures', 1);
    }
}
