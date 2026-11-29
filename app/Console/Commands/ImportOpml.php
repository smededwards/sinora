<?php

namespace App\Console\Commands;

use App\Models\Feed;
use App\Models\Tag;
use App\Services\FeedRefreshService;
use Illuminate\Console\Command;
use SimpleXMLElement;

class ImportOpml extends Command
{
    protected $signature = 'sinora:import-opml {path} {--skip=* : Feed URLs to omit from the initial import}';

    protected $description = 'Import RSS and Atom feeds from an OPML file';

    public function handle(FeedRefreshService $refresh): int
    {
        $opml = simplexml_load_file($this->argument('path'), SimpleXMLElement::class, LIBXML_NOCDATA);
        if (! $opml) {
            $this->error('The OPML file could not be parsed.');

            return self::FAILURE;
        }

        $skips = $this->option('skip');
        $imported = 0;

        foreach ($opml->body->outline as $folder) {
            $tag = Tag::firstOrCreate(['name' => (string) ($folder['title'] ?: $folder['text'])]);

            foreach ($folder->outline as $outline) {
                $url = (string) $outline['xmlUrl'];
                if ($url === '' || in_array($url, $skips, true)) {
                    continue;
                }

                $feed = Feed::updateOrCreate(['xml_url' => $url], [
                    'title' => (string) ($outline['title'] ?: $outline['text']),
                    'html_url' => (string) $outline['htmlUrl'] ?: null,
                    'health_status' => 'pending',
                ]);

                $feed->tags()->syncWithoutDetaching([$tag->id]);
                $imported++;
                $refresh->refresh($feed);

            }
        }

        $this->info("Imported {$imported} feed memberships.");

        return self::SUCCESS;
    }
}
