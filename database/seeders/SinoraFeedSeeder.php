<?php

namespace Database\Seeders;

use App\Models\Feed;
use App\Models\Tag;
use Illuminate\Database\Seeder;

class SinoraFeedSeeder extends Seeder
{
    public function run(): void
    {
        $feeds = [
            ['Technology & Web Engineering', 'Ars Technica', 'https://feeds.arstechnica.com/arstechnica/index'],
            ['Technology & Web Engineering', 'TechCrunch', 'https://techcrunch.com/feed/'],
            ['News & Current Affairs', 'Deutsche Welle - All English News', 'https://rss.dw.com/xml/rss-en-all'],
            ['News & Current Affairs', 'Sky News - Home', 'https://feeds.skynews.com/feeds/rss/home.xml'],
            ['News & Current Affairs', 'ProPublica', 'https://www.propublica.org/feeds/propublica/main'],
            ['PHP & Backend', 'PHP.net News', 'https://www.php.net/feed.atom'],
            ['Poetry & Literature', 'Poetry Foundation - Poem of the Day', 'https://www.poetryfoundation.org/rss/poemoftheday'],
            ['Metal', 'The Quietus', 'https://thequietus.com/feed/'],
        ];

        foreach ($feeds as [$tagName, $title, $url]) {
            $tag = Tag::firstOrCreate(['name' => $tagName]);
            $feed = Feed::updateOrCreate(['xml_url' => $url], ['title' => $title, 'health_status' => 'pending']);
            $feed->tags()->syncWithoutDetaching([$tag->id]);
        }
    }
}
