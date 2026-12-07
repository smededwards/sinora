<?php

namespace App\Services;

use Carbon\Carbon;
use SimpleXMLElement;
use Throwable;

class FeedParser
{
    /** @return array{title:string, format:string, items:list<array<string, mixed>>} */
    public function parse(string $xml): array
    {
        libxml_use_internal_errors(true);
        $xml = ltrim($xml, "\xEF\xBB\xBF \t\r\n");
        $feed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NOCDATA);
        if (! $feed) {
            $errors = libxml_get_errors();
            libxml_clear_errors();
            $detail = $errors[0]->message ?? 'Unknown XML parsing error.';
            throw new \RuntimeException('Feed XML parse failed: '.trim($detail));
        }
        libxml_clear_errors();

        $isAtom = strtolower($feed->getName()) === 'feed';
        $items = [];
        $nodes = $isAtom ? ($feed->entry ?? []) : ($feed->channel->item ?? []);

        foreach ($nodes as $item) {
            $contentNamespace = $item->children('http://purl.org/rss/1.0/modules/content/');
            $content = (string) ($contentNamespace->encoded ?? $item->description ?? $item->summary ?? $item->content ?? '');
            $url = $isAtom ? $this->atomUrl($item) : (string) ($item->link ?? '');
            $guid = $this->normaliseGuid((string) ($item->guid ?? $item->id ?? $url));
            $image = $this->imageUrl($item);

            if ($guid === '' || $url === '') {
                continue;
            }

            $date = (string) ($item->pubDate ?? $item->published ?? $item->updated ?? '');
            $items[] = [
                'guid' => $guid,
                'title' => trim((string) ($item->title ?? 'Untitled')),
                'url' => $url,
                'author' => $this->authorName($item),
                'content' => trim($content) ?: null,
                'image_url' => $image,
                'published_at' => $this->parseDate($date),
            ];
        }

        return [
            'title' => trim((string) ($isAtom ? $feed->title : $feed->channel->title)),
            'format' => $isAtom ? 'atom' : 'rss',
            'items' => $items,
        ];
    }

    private function atomUrl(SimpleXMLElement $item): string
    {
        foreach ($item->link as $link) {
            $attributes = $link->attributes();
            if ((string) ($attributes['rel'] ?? 'alternate') === 'alternate' && (string) ($attributes['href'] ?? '') !== '') {
                return (string) $attributes['href'];
            }
        }

        return (string) ($item->link ?? '');
    }

    private function imageUrl(SimpleXMLElement $item): ?string
    {
        foreach (['media', 'enclosure'] as $namespace) {
            foreach ($item->children($namespace, true) as $node) {
                $attributes = $node->attributes();
                $url = (string) ($attributes['url'] ?? $attributes['href'] ?? '');
                if ($url && (str_contains((string) ($attributes['type'] ?? ''), 'image') || $namespace === 'media')) {
                    return $url;
                }
            }
        }

        return null;
    }

    /**
     * Return the first usable author value from common RSS and Atom namespaces.
     *
     * @param  SimpleXMLElement  $item  The feed item being parsed.
     * @return string|null The author name, or null when the feed omits it.
     */
    private function authorName(SimpleXMLElement $item): ?string
    {
        $author = (string) ($item->author->name ?? $item->author ?? '');
        if ($author === '') {
            $author = (string) ($item->children('http://purl.org/dc/elements/1.1/')->creator ?? '');
        }
        if ($author === '') {
            $author = (string) ($item->children('http://www.itunes.com/dtds/podcast-1.0.dtd')->author ?? '');
        }

        return trim($author) ?: null;
    }

    /**
     * Keep feed identifiers within the database limit without losing stability.
     *
     * @param  string  $guid  The publisher-provided identifier.
     * @return string The original identifier or a stable digest for long values.
     */
    private function normaliseGuid(string $guid): string
    {
        return strlen($guid) > 255 ? 'sha256:'.hash('sha256', $guid) : $guid;
    }

    /**
     * Parse an item date without rejecting the rest of a valid feed.
     *
     * @param  string  $date  The publisher-provided date.
     * @return Carbon|null The parsed date, or null when the value is invalid.
     */
    private function parseDate(string $date): ?Carbon
    {
        if ($date === '') {
            return null;
        }

        try {
            return Carbon::parse($date);
        } catch (Throwable) {
            return null;
        }
    }
}
