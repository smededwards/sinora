<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ArticleContentExtractor
{
    /**
     * Create the article content extractor.
     *
     * @param  OutboundUrlPolicy  $urlPolicy  The server-side URL safety policy.
     */
    public function __construct(private OutboundUrlPolicy $urlPolicy) {}

    /**
     * Fetch and store readable content from an article's canonical URL.
     *
     * The existing feed content remains intact when fetching or extraction
     * fails, so a publisher's excerpt is always a safe fallback.
     */
    public function extract(Article $article): void
    {
        $article->update([
            'extraction_status' => 'fetching',
            'extraction_error' => null,
        ]);

        try {
            $this->urlPolicy->assertAllowed($article->url);
            $response = Http::withHeaders(['Accept' => 'text/html'])
                ->withUserAgent('Sinora/0.1 (+https://app.sinora.local)')
                ->withOptions($this->urlPolicy->requestOptions($article->url))
                ->connectTimeout(10)
                ->timeout(25)
                ->get($article->url);

            if (! $response->successful()) {
                throw new RuntimeException("HTTP {$response->status()} while fetching the article.");
            }

            $contentType = strtolower((string) $response->header('Content-Type'));
            if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/xhtml+xml')) {
                throw new RuntimeException('The article URL did not return HTML.');
            }

            $content = $this->extractHtml($this->urlPolicy->readBody($response), $article->url);
            if ($content === null) {
                throw new RuntimeException('No readable article body was found.');
            }

            $article->update([
                'content' => $content,
                'content_source' => 'extracted',
                'extraction_status' => 'available',
                'extraction_error' => null,
                'extracted_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $article->update([
                'extraction_status' => 'failed',
                'extraction_error' => Str::limit($exception->getMessage(), 1000, ''),
            ]);

            throw $exception;
        }
    }

    /**
     * Extract a safe readable HTML fragment from a source page.
     *
     * This is intentionally conservative for the PHP MVP: prefer semantic
     * article containers, remove page chrome and dangerous elements, and keep
     * the original excerpt when the result is too short to be trustworthy.
     */
    public function extractHtml(string $html, string $baseUrl): ?string
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $this->removeNodes($xpath, '//script|//style|//noscript|//nav|//header|//footer|//aside|//form|//iframe|//object|//embed|//svg|//canvas|//button|//input|//textarea|//select');

        $candidates = $xpath->query('//article|//main|//*[@role="main"]|//*[contains(concat(" ", normalize-space(@class), " "), " article-content ")]|//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]|//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]|//*[contains(concat(" ", normalize-space(@class), " "), " article-body ")]|//*[contains(concat(" ", normalize-space(@class), " "), " story-body ")]');
        $candidate = $this->longestCandidate($candidates);
        if (! $candidate) {
            $candidate = $document->getElementsByTagName('body')->item(0);
        }

        if (! $candidate) {
            return null;
        }

        $this->sanitizeNode($candidate, $baseUrl);
        $text = trim((string) preg_replace('/\s+/u', ' ', $candidate->textContent ?? ''));
        if (mb_strlen($text) < 200) {
            return null;
        }

        $content = trim($document->saveHTML($candidate));

        return $content !== '' ? $content : null;
    }

    /**
     * Remove nodes that belong to page chrome or executable content.
     */
    private function removeNodes(\DOMXPath $xpath, string $query): void
    {
        $nodes = $xpath->query($query);
        if (! $nodes) {
            return;
        }

        foreach (iterator_to_array($nodes) as $node) {
            $node->parentNode?->removeChild($node);
        }
    }

    /**
     * Select the semantic container with the largest amount of text.
     */
    private function longestCandidate(?\DOMNodeList $candidates): ?\DOMNode
    {
        if (! $candidates || $candidates->length === 0) {
            return null;
        }

        $longest = null;
        $longestLength = 0;
        foreach ($candidates as $candidate) {
            $length = mb_strlen(trim((string) preg_replace('/\s+/u', ' ', $candidate->textContent ?? '')));
            if ($length > $longestLength) {
                $longest = $candidate;
                $longestLength = $length;
            }
        }

        return $longest;
    }

    /**
     * Strip unsafe attributes and resolve the links retained in the fragment.
     */
    private function sanitizeNode(\DOMNode $node, string $baseUrl): void
    {
        if (! $node instanceof \DOMElement) {
            foreach (iterator_to_array($node->childNodes) as $child) {
                $this->sanitizeNode($child, $baseUrl);
            }

            return;
        }

        foreach (iterator_to_array($node->attributes) as $attribute) {
            if (! in_array(strtolower($attribute->name), ['href', 'src', 'alt', 'title'], true)) {
                $node->removeAttribute($attribute->name);
            }
        }

        foreach (['href', 'src'] as $attribute) {
            if ($node->hasAttribute($attribute)) {
                $url = $this->absoluteUrl($node->getAttribute($attribute), $baseUrl);
                if ($url === null) {
                    $node->removeAttribute($attribute);
                } else {
                    $node->setAttribute($attribute, $url);
                }
            }
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->sanitizeNode($child, $baseUrl);
        }
    }

    /**
     * Resolve HTTP links while rejecting javascript, data and fragment URLs.
     */
    private function absoluteUrl(string $url, string $baseUrl): ?string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '#')) {
            return null;
        }

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || ! isset($base['scheme'], $base['host'])) {
            return null;
        }

        $origin = $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '');
        if (str_starts_with($url, '//')) {
            return $base['scheme'].':'.$url;
        }
        if (str_starts_with($url, '/')) {
            return $origin.$url;
        }

        $path = $base['path'] ?? '/';
        $directory = rtrim(str_replace('\\', '/', dirname($path)), '/');

        return $origin.'/'.ltrim($directory.'/'.$url, '/');
    }
}
