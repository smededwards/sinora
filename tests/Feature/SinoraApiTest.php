<?php

namespace Tests\Feature;

use App\Jobs\ExtractArticleContent;
use App\Jobs\RefreshFeed;
use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Feed;
use App\Models\FeedRefresh;
use App\Models\Tag;
use App\Models\User;
use App\Services\FeedRefreshService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SinoraApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unauthenticated_article_requests_are_rejected(): void
    {
        $this->getJson('/api/articles')->assertUnauthorized();
    }

    /**
     * Verify that API guests without JSON headers receive an unauthorized response.
     */
    public function test_unauthenticated_browser_requests_to_the_api_are_rejected(): void
    {
        $this->get('/api/articles')->assertUnauthorized();
    }

    public function test_valid_login_returns_a_personal_access_token(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test', 'password' => 'secret']);

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret']);

        $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'sinora-client']);
    }

    /**
     * Verify that repeated login attempts are rate limited per email and address.
     */
    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test', 'password' => 'secret']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertStatus(422);
        }

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret'])
            ->assertTooManyRequests();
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

    /**
     * Verify that bounded bulk actions update only the selected articles.
     */
    public function test_bulk_actions_update_selected_articles(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $selected = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'selected',
            'title' => 'Selected article',
            'url' => 'https://example.test/selected',
        ]);
        $notSelected = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'not-selected',
            'title' => 'Not selected article',
            'url' => 'https://example.test/not-selected',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/articles/bulk-action', [
                'article_ids' => [$selected->id],
                'action' => 'mark_read',
            ])
            ->assertOk()
            ->assertJsonPath('updated', 1);

        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $selected->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseMissing('article_states', [
            'user_id' => $user->id,
            'article_id' => $notSelected->id,
        ]);
    }

    /**
     * Verify that article search matches extracted content and feed metadata.
     */
    public function test_article_search_matches_content_and_feed_metadata(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Technology Weekly', 'xml_url' => 'https://example.test/feed.xml']);
        $matching = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'search-one',
            'title' => 'A quiet headline',
            'url' => 'https://example.test/search-one',
            'content' => '<p>Readable content about observability.</p>',
        ]);
        Article::create([
            'feed_id' => $feed->id,
            'guid' => 'search-two',
            'title' => 'Another headline',
            'url' => 'https://example.test/search-two',
            'content' => '<p>Nothing relevant here.</p>',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?q=observability')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $matching->id);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?q=Technology')
            ->assertOk()
            ->assertJsonCount(2);
    }

    /**
     * Verify that the main queue hides the same canonical story from overlapping feeds.
     */
    public function test_latest_articles_deduplicate_shared_urls_but_feed_views_keep_their_items(): void
    {
        $user = User::factory()->create();
        $mainFeed = Feed::create(['title' => 'BBC News', 'xml_url' => 'https://example.test/main.xml']);
        $categoryFeed = Feed::create(['title' => 'BBC UK', 'xml_url' => 'https://example.test/uk.xml']);
        $url = 'https://example.test/news/shared-story';
        $mainArticle = Article::create([
            'feed_id' => $mainFeed->id,
            'guid' => 'main-shared-story',
            'title' => 'Shared story',
            'url' => $url,
            'content' => str_repeat('Full article text. ', 500),
        ]);
        $categoryArticle = Article::create([
            'feed_id' => $categoryFeed->id,
            'guid' => 'category-shared-story',
            'title' => 'Shared story',
            'url' => $url,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonMissingPath('0.content')
            ->assertJsonPath('0.id', $mainArticle->id);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?feed_id='.$categoryFeed->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $categoryArticle->id);
    }

    /**
     * Verify that reader navigation exposes unread counts and scopes article queues.
     */
    public function test_navigation_returns_unread_counts_for_feeds_and_tags(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Technology']);
        $feed = Feed::create(['title' => 'Technology Weekly', 'xml_url' => 'https://example.test/technology.xml']);
        $feed->tags()->attach($tag);
        $unread = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'navigation-unread',
            'title' => 'Unread article',
            'url' => 'https://example.test/navigation-unread',
        ]);
        $read = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'navigation-read',
            'title' => 'Read article',
            'url' => 'https://example.test/navigation-read',
        ]);
        ArticleState::create([
            'user_id' => $user->id,
            'article_id' => $read->id,
            'is_read' => true,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/navigation')
            ->assertOk()
            ->assertJsonPath('feeds.0.unread_count', 1)
            ->assertJsonPath('tags.0.unread_count', 1);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?feed_id='.$feed->id)
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $read->id])
            ->assertJsonFragment(['id' => $unread->id]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?tag_id='.$tag->id)
            ->assertOk()
            ->assertJsonCount(2);
    }

    /**
     * Verify that a failed article extraction can be retried independently.
     */
    public function test_article_extraction_can_be_retried(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'retry-one',
            'title' => 'Retry article',
            'url' => 'https://example.test/retry-one',
            'content' => '<p>Feed excerpt</p>',
            'content_source' => 'feed',
            'extraction_status' => 'failed',
            'extraction_error' => 'HTTP 403 while fetching the article.',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/articles/{$article->id}/extract")
            ->assertAccepted()
            ->assertJson(['article_id' => $article->id, 'extraction_status' => 'pending']);

        $this->assertDatabaseHas('articles', [
            'id' => $article->id,
            'extraction_status' => 'pending',
            'extraction_error' => null,
        ]);
        Queue::assertPushed(ExtractArticleContent::class, fn (ExtractArticleContent $job): bool => $job->article->is($article));
        $this->assertSame("article:{$article->id}", (new ExtractArticleContent($article))->uniqueId());
    }

    /**
     * Verify that the API dispatches one refresh job per configured feed.
     */
    public function test_refresh_queues_a_job_for_each_feed(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        Http::fake([
            'https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
            </item></channel></rss>
            XML),
            'https://example.test/one' => Http::response(
                '<html><body><main><p>'.str_repeat('Full article content. ', 30).'</p></main></body></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);
        $user = User::factory()->create();
        $feed = Feed::create([
            'title' => 'Example',
            'xml_url' => 'https://example.test/feed.xml',
            'health_status' => 'error',
            'last_error' => 'Previous refresh failed.',
        ]);

        $this->actingAs($user, 'sanctum')->postJson('/api/refresh')->assertAccepted()->assertJsonPath('queued', 1);

        Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job): bool => $job->feed->is($feed) && $job->queue === 'feeds');
        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'health_status' => 'pending',
            'last_error' => null,
        ]);
    }

    /**
     * Verify that a feed can be added, tagged, and queued for its first refresh.
     */
    public function test_feed_can_be_added_and_tagged(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Technology']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/feeds', [
                'xml_url' => 'https://example.test/technology.xml',
                'tag_id' => $tag->id,
            ])
            ->assertAccepted()
            ->assertJsonPath('feed.title', 'example.test')
            ->assertJsonPath('feed.xml_url', 'https://example.test/technology.xml')
            ->assertJsonPath('feed.tags.0.id', $tag->id)
            ->assertJsonPath('queued', 1);

        $feed = Feed::query()->where('xml_url', 'https://example.test/technology.xml')->firstOrFail();
        $this->assertDatabaseHas('feed_tag', ['feed_id' => $feed->id, 'tag_id' => $tag->id]);
        Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job): bool => $job->feed->is($feed));
    }

    /**
     * Verify that adding a feed can create and attach a new tag.
     */
    public function test_feed_can_create_a_new_tag(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/feeds', [
                'xml_url' => 'https://example.test/design.xml',
                'tag_name' => 'Design',
            ])
            ->assertAccepted()
            ->assertJsonPath('feed.tags.0.name', 'Design');

        $feed = Feed::query()->where('xml_url', 'https://example.test/design.xml')->firstOrFail();
        $tag = Tag::query()->where('name', 'Design')->firstOrFail();
        $this->assertDatabaseHas('feed_tag', ['feed_id' => $feed->id, 'tag_id' => $tag->id]);
    }

    /**
     * Verify that a tag can be renamed without changing its feed associations.
     */
    public function test_tag_can_be_renamed(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Old name']);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/tags/{$tag->id}", ['name' => 'New name'])
            ->assertOk()
            ->assertJsonPath('tag.name', 'New name');

        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => 'New name']);
    }

    /**
     * Verify that a tag cannot be renamed to another existing tag.
     */
    public function test_tag_rename_rejects_duplicate_names(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Existing']);
        $otherTag = Tag::create(['name' => 'Other']);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/tags/{$otherTag->id}", ['name' => $tag->name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    /**
     * Verify that deleting a tag keeps its feeds and removes only associations.
     */
    public function test_tag_can_be_deleted_without_deleting_feeds(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Remove me']);
        $feed = Feed::create(['title' => 'Keep me', 'xml_url' => 'https://example.test/keep.xml']);
        $feed->tags()->attach($tag);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/tags/{$tag->id}")
            ->assertOk()
            ->assertJson(['tag_id' => $tag->id]);

        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        $this->assertDatabaseMissing('feed_tag', ['feed_id' => $feed->id, 'tag_id' => $tag->id]);
        $this->assertDatabaseHas('feeds', ['id' => $feed->id]);
    }

    /**
     * Verify that adding an existing feed is idempotent and does not queue duplicate work.
     */
    public function test_adding_an_existing_feed_does_not_queue_a_duplicate(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $feed = Feed::create([
            'title' => 'Existing feed',
            'xml_url' => 'https://example.test/existing.xml',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/feeds', ['xml_url' => $feed->xml_url])
            ->assertOk()
            ->assertJsonPath('feed.id', $feed->id)
            ->assertJsonPath('queued', 0);

        Queue::assertNotPushed(RefreshFeed::class);
        $this->assertDatabaseCount('feeds', 1);
    }

    /**
     * Verify that adding a private feed URL is rejected before persistence.
     */
    public function test_private_feed_urls_are_rejected_when_added(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/feeds', ['xml_url' => 'http://127.0.0.1/feed.xml'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('xml_url');

        $this->assertDatabaseCount('feeds', 0);
    }

    /**
     * Verify that a failed feed can be reset and queued for a targeted retry.
     */
    public function test_failed_feed_retry_queues_one_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $feed = Feed::create([
            'title' => 'Broken feed',
            'xml_url' => 'https://example.test/feed.xml',
            'health_status' => 'error',
        ]);
        $feed->update(['failure_count' => 2, 'last_error' => 'HTTP 503']);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/feeds/{$feed->id}/refresh")
            ->assertAccepted()
            ->assertJson(['queued' => 1, 'feed_id' => $feed->id]);

        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'health_status' => 'pending',
            'last_error' => null,
        ]);
        Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job): bool => $job->feed->is($feed));
    }

    /**
     * Verify that authenticated clients can inspect recent feed refresh attempts.
     */
    public function test_feed_refresh_history_returns_recent_attempts(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        FeedRefresh::create([
            'feed_id' => $feed->id,
            'status' => 'failed',
            'error' => 'HTTP 503 response from feed.',
            'retryable' => true,
            'started_at' => now()->subMinute(),
            'completed_at' => now()->subMinute(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/feeds/{$feed->id}/refresh-history")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.status', 'failed')
            ->assertJsonPath('0.retryable', true)
            ->assertJsonPath('0.error', 'HTTP 503 response from feed.');
    }

    /**
     * Verify that a queued refresh job ingests feed articles.
     */
    public function test_refresh_job_stores_articles_from_a_feed(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
            </item></channel></rss>
            XML)]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        (new RefreshFeed($feed))->handle(app(FeedRefreshService::class));

        $this->assertDatabaseHas('articles', ['feed_id' => $feed->id, 'guid' => 'one']);
        $this->assertDatabaseHas('feeds', ['id' => $feed->id, 'health_status' => 'reachable']);
    }

    /**
     * Verify that canonical article content replaces the feed excerpt after extraction.
     */
    public function test_refresh_dispatches_canonical_article_extraction(): void
    {
        Http::fake([
            'https://example.test/feed.xml' => Http::response(<<<'XML'
            <rss version="2.0"><channel><title>Example</title><item>
                <guid>one</guid><title>First article</title><link>https://example.test/one</link>
                <description>Feed excerpt</description>
            </item></channel></rss>
            XML),
            'https://example.test/one' => Http::response(
                '<html><body><article><h1>Full article</h1><p>'.str_repeat('Full article content. ', 30).'</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);

        (new RefreshFeed($feed))->handle(app(FeedRefreshService::class));

        $this->assertDatabaseHas('articles', [
            'feed_id' => $feed->id,
            'guid' => 'one',
            'content_source' => 'extracted',
            'extraction_status' => 'available',
        ]);
        $this->assertDatabaseMissing('articles', ['content' => 'Feed excerpt']);
    }

    /**
     * Verify that downloading an article returns the content required for local storage.
     */
    public function test_download_returns_article_content_and_featured_image(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'download-one',
            'title' => 'Downloadable article',
            'url' => 'https://example.test/download-one',
            'content' => '<p>Offline content.</p>',
            'image_url' => 'https://example.test/offline.jpg',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/articles/{$article->id}/download")
            ->assertOk()
            ->assertJsonPath('article.content', '<p>Offline content.</p>')
            ->assertJsonPath('article.image_url', 'https://example.test/offline.jpg');

        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $article->id,
        ]);
    }

    /**
     * Verify that a feed download marks and returns every article in that feed.
     */
    public function test_feed_download_returns_all_feed_articles(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        Article::create(['feed_id' => $feed->id, 'guid' => 'one', 'title' => 'One', 'url' => 'https://example.test/one']);
        Article::create(['feed_id' => $feed->id, 'guid' => 'two', 'title' => 'Two', 'url' => 'https://example.test/two']);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/feeds/{$feed->id}/download")
            ->assertOk()
            ->assertJsonPath('downloaded', 2)
            ->assertJsonCount(2, 'articles');

        $this->assertDatabaseCount('article_states', 2);
    }

    /**
     * Verify that collection downloads return bounded cursor pages.
     */
    public function test_feed_download_returns_bounded_cursor_pages(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        Article::create(['feed_id' => $feed->id, 'guid' => 'one', 'title' => 'One', 'url' => 'https://example.test/one']);
        Article::create(['feed_id' => $feed->id, 'guid' => 'two', 'title' => 'Two', 'url' => 'https://example.test/two']);

        $firstPage = $this->actingAs($user, 'sanctum')
            ->postJson("/api/feeds/{$feed->id}/download?limit=1")
            ->assertOk()
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('downloaded', 1);

        $this->assertNotNull($firstPage->json('next_cursor'));
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/feeds/{$feed->id}/download?limit=1&cursor=".urlencode($firstPage->json('next_cursor')))
            ->assertOk()
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('downloaded', 1)
            ->assertJsonPath('next_cursor', null);

        $this->assertDatabaseCount('article_states', 2);
    }

    /**
     * Verify that a tag download spans all feeds attached to that tag.
     */
    public function test_tag_download_returns_articles_from_tagged_feeds(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Technology']);
        $firstFeed = Feed::create(['title' => 'First', 'xml_url' => 'https://example.test/first.xml']);
        $secondFeed = Feed::create(['title' => 'Second', 'xml_url' => 'https://example.test/second.xml']);
        $firstFeed->tags()->attach($tag);
        $secondFeed->tags()->attach($tag);
        Article::create(['feed_id' => $firstFeed->id, 'guid' => 'one', 'title' => 'One', 'url' => 'https://example.test/one']);
        Article::create(['feed_id' => $secondFeed->id, 'guid' => 'two', 'title' => 'Two', 'url' => 'https://example.test/two']);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tags/{$tag->id}/download")
            ->assertOk()
            ->assertJsonPath('downloaded', 2)
            ->assertJsonCount(2, 'articles');

        $this->assertDatabaseCount('article_states', 2);
    }

    /**
     * Verify that an article can be removed from the server download set.
     */
    public function test_download_can_be_removed(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'remove-one',
            'title' => 'Remove me',
            'url' => 'https://example.test/remove-one',
        ]);

        $this->actingAs($user, 'sanctum')->postJson("/api/articles/{$article->id}/download");

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/articles/{$article->id}/download")
            ->assertOk()
            ->assertJsonPath('downloaded_at', null);

        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $article->id,
            'downloaded_at' => null,
        ]);
    }

    public function test_capture_is_created_once_for_a_user_and_url(): void
    {
        $user = User::factory()->create();
        $payload = ['url' => 'https://example.test/story', 'title' => 'A story'];

        $this->actingAs($user, 'sanctum')->postJson('/api/captures', $payload)->assertCreated();
        $this->actingAs($user, 'sanctum')->postJson('/api/captures', $payload)->assertOk();

        $this->assertDatabaseCount('captures', 1);
    }

    /**
     * Verify that captures cannot store private network destinations.
     */
    public function test_capture_rejects_private_network_urls(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/captures', ['url' => 'http://127.0.0.1:8080/story'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        $this->assertDatabaseCount('captures', 0);
    }

    /**
     * Verify that captures reject credentials and non-standard ports.
     */
    public function test_capture_rejects_unsafe_url_variants(): void
    {
        $user = User::factory()->create();

        foreach (['https://user:pass@example.test/story', 'https://example.test:8443/story'] as $url) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/captures', ['url' => $url])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('url');
        }

        $this->assertDatabaseCount('captures', 0);
    }

    /**
     * Verify that an article detail response includes content, media, and state.
     */
    public function test_article_detail_includes_feed_content_and_personal_state(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'detail-one',
            'title' => 'A detailed article',
            'url' => 'https://example.test/detail-one',
            'content' => '<p>Read this inside Sinora.</p>',
            'image_url' => 'https://example.test/image.jpg',
        ]);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/articles/{$article->id}/state", ['is_saved' => true]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/articles/{$article->id}")
            ->assertOk()
            ->assertJsonPath('content', '<p>Read this inside Sinora.</p>')
            ->assertJsonPath('image_url', 'https://example.test/image.jpg')
            ->assertJsonPath('is_saved', true);
    }

    /**
     * Verify that article filters respect the authenticated user's state.
     */
    public function test_article_filters_only_return_matching_personal_state(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $saved = Article::create(['feed_id' => $feed->id, 'guid' => 'saved', 'title' => 'Saved', 'url' => 'https://example.test/saved']);
        $unread = Article::create(['feed_id' => $feed->id, 'guid' => 'unread', 'title' => 'Unread', 'url' => 'https://example.test/unread']);
        $this->actingAs($user, 'sanctum')->patchJson("/api/articles/{$saved->id}/state", ['is_saved' => true]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?filter=saved')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $saved->id);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/articles?filter=unread')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $saved->id])
            ->assertJsonFragment(['id' => $unread->id]);
    }

    /**
     * Verify that bulk read state changes preserve other personal state fields.
     */
    public function test_mark_all_read_updates_active_feed_articles(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/feed.xml']);
        $first = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'bulk-one',
            'title' => 'First article',
            'url' => 'https://example.test/bulk-one',
        ]);
        $second = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'bulk-two',
            'title' => 'Second article',
            'url' => 'https://example.test/bulk-two',
        ]);
        $unsubscribedFeed = Feed::create([
            'title' => 'Unsubscribed',
            'xml_url' => 'https://example.test/unsubscribed.xml',
            'subscribed' => false,
        ]);
        $unsubscribed = Article::create([
            'feed_id' => $unsubscribedFeed->id,
            'guid' => 'bulk-three',
            'title' => 'Unsubscribed article',
            'url' => 'https://example.test/bulk-three',
        ]);
        ArticleState::create([
            'user_id' => $user->id,
            'article_id' => $first->id,
            'is_saved' => true,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/articles/mark-all-read')
            ->assertOk()
            ->assertJson(['updated' => 2]);

        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $first->id,
            'is_read' => true,
            'is_saved' => true,
        ]);
        $this->assertDatabaseHas('article_states', [
            'user_id' => $user->id,
            'article_id' => $second->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseMissing('article_states', [
            'user_id' => $user->id,
            'article_id' => $unsubscribed->id,
        ]);
    }

    /**
     * Verify that unsubscribing hides a feed without removing its articles.
     */
    public function test_feed_can_be_unsubscribed_without_deleting_articles(): void
    {
        $user = User::factory()->create();
        $feed = Feed::create(['title' => 'Example', 'xml_url' => 'https://example.test/unsubscribe.xml']);
        $article = Article::create([
            'feed_id' => $feed->id,
            'guid' => 'kept-article',
            'title' => 'Kept article',
            'url' => 'https://example.test/kept-article',
        ]);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/feeds/{$feed->id}")
            ->assertOk()
            ->assertJson(['feed_id' => $feed->id, 'subscribed' => false]);

        $this->assertDatabaseHas('feeds', ['id' => $feed->id, 'subscribed' => false]);
        $this->assertDatabaseHas('articles', ['id' => $article->id]);
        $this->actingAs($user, 'sanctum')->getJson('/api/feeds')->assertOk()->assertJsonCount(0);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/feeds/{$feed->id}/refresh")
            ->assertUnprocessable();
    }

    /**
     * Verify that adding an unsubscribed URL resubscribes and refreshes it.
     */
    public function test_adding_an_unsubscribed_feed_resubscribes_and_queues_refresh(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $feed = Feed::create([
            'title' => 'Example',
            'xml_url' => 'https://example.test/resubscribe.xml',
            'subscribed' => false,
            'health_status' => 'error',
            'last_error' => 'The feed was unavailable.',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/feeds', ['xml_url' => $feed->xml_url])
            ->assertAccepted()
            ->assertJson(['queued' => 1]);

        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'subscribed' => true,
            'health_status' => 'pending',
            'last_error' => null,
        ]);
        Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job): bool => $job->feed->is($feed));
    }
}
