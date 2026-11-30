<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use Illuminate\Http\Response;
use XMLWriter;

class OpmlController extends Controller
{
    /**
     * Export the configured feeds and tag folders as OPML 2.0.
     *
     * @return Response The downloadable OPML document.
     */
    public function export(): Response
    {
        $feeds = Feed::query()->where('subscribed', true)->with('tags')->orderBy('title')->get();
        $tags = $feeds->flatMap->tags->unique('id')->sortBy('name');
        $feedsByTag = $tags->mapWithKeys(fn ($tag): array => [
            $tag->id => $feeds->filter(fn (Feed $feed): bool => $feed->tags->contains('id', $tag->id)),
        ]);
        $untaggedFeeds = $feeds->filter(fn (Feed $feed): bool => $feed->tags->isEmpty());

        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('opml');
        $writer->writeAttribute('version', '2.0');
        $writer->startElement('head');
        $writer->writeElement('title', 'Sinora feeds');
        $writer->endElement();
        $writer->startElement('body');

        foreach ($tags as $tag) {
            $writer->startElement('outline');
            $writer->writeAttribute('text', $tag->name);
            $writer->writeAttribute('title', $tag->name);
            foreach ($feedsByTag->get($tag->id, collect()) as $feed) {
                $this->writeFeedOutline($writer, $feed);
            }
            $writer->endElement();
        }

        foreach ($untaggedFeeds as $feed) {
            $this->writeFeedOutline($writer, $feed);
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return response($writer->flush())
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="sinora-feeds.opml"');
    }

    /**
     * Write one feed outline with the standard RSS and HTML URLs.
     *
     * @param  XMLWriter  $writer  The active OPML writer.
     * @param  Feed  $feed  The feed to serialise.
     */
    private function writeFeedOutline(XMLWriter $writer, Feed $feed): void
    {
        $writer->startElement('outline');
        $writer->writeAttribute('type', 'rss');
        $writer->writeAttribute('text', $feed->title);
        $writer->writeAttribute('title', $feed->title);
        $writer->writeAttribute('xmlUrl', $feed->xml_url);
        if ($feed->html_url) {
            $writer->writeAttribute('htmlUrl', $feed->html_url);
        }
        $writer->endElement();
    }
}
