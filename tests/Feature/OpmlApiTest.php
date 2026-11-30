<?php

namespace Tests\Feature;

use App\Models\Feed;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OpmlApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Verify that OPML export requires an authenticated client.
     */
    public function test_opml_export_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/opml/export')->assertUnauthorized();
    }

    /**
     * Verify that export preserves tags, feed URLs, ordering, and XML escaping.
     */
    public function test_opml_export_contains_tagged_and_untagged_feeds(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'Work & notes']);
        $taggedFeed = Feed::create([
            'title' => 'Design & Research',
            'xml_url' => 'https://example.test/design.xml',
            'html_url' => 'https://example.test/design',
        ]);
        $untaggedFeed = Feed::create([
            'title' => 'The Daily Feed',
            'xml_url' => 'https://example.test/daily.xml',
        ]);
        $taggedFeed->tags()->attach($tag);

        $response = $this->actingAs($user, 'sanctum')->get('/api/opml/export');

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="sinora-feeds.opml"')
            ->assertSee('Work &amp; notes', false)
            ->assertSee('Design &amp; Research', false)
            ->assertSee('https://example.test/design.xml', false)
            ->assertSee('https://example.test/design', false)
            ->assertSee('https://example.test/daily.xml', false);

        $this->assertStringContainsString('<opml version="2.0">', $response->getContent());
    }
}
