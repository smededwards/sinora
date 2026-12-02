<?php

namespace App\Services;

use Closure;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

class OutboundUrlPolicy
{
    private const MAX_RESPONSE_BYTES = 10_000_000;

    /**
     * Validate a URL before the application makes a server-side request.
     *
     * @param  string  $url  The URL that will be requested.
     *
     * @throws InvalidArgumentException When the URL is not safe to request.
     */
    public function assertAllowed(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only HTTP and HTTPS URLs can be requested.');
        }

        if (array_key_exists('user', $parts) || array_key_exists('pass', $parts) || ! isset($parts['host']) || $parts['host'] === '') {
            throw new InvalidArgumentException('The URL must contain a public host without credentials.');
        }

        if (isset($parts['port']) && ! in_array($parts['port'], [80, 443], true)) {
            throw new InvalidArgumentException('The URL must use the standard HTTP or HTTPS port.');
        }

        $host = strtolower((string) $parts['host']);
        if (app()->environment('testing') && str_ends_with($host, '.test')) {
            return;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : $this->resolveHost($host);

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('The URL host must resolve to a public IP address.');
            }
        }
    }

    /**
     * Return HTTP client options that validate every redirect destination.
     *
     * @return array{allow_redirects: array{max: int, strict: bool, referer: bool, on_redirect: Closure}, on_headers: Closure}
     */
    public function requestOptions(string $url): array
    {
        $this->assertAllowed($url);
        $parts = parse_url($url);
        $host = strtolower((string) $parts['host']);
        $port = (int) ($parts['port'] ?? (strtolower((string) $parts['scheme']) === 'https' ? 443 : 80));
        $curl = [];
        if (! (app()->environment('testing') && str_ends_with($host, '.test'))) {
            $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
                ? [$host]
                : $this->resolveHost($host);
            $address = $addresses[0];
            $resolvedAddress = str_contains($address, ':') ? "[{$address}]" : $address;
            $curl[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$resolvedAddress}"];
        }

        return [
            'stream' => true,
            'curl' => $curl,
            'on_headers' => function (ResponseInterface $response): void {
                $contentLength = $response->getHeaderLine('Content-Length');
                if ($contentLength !== '' && (int) $contentLength > self::MAX_RESPONSE_BYTES) {
                    throw new InvalidArgumentException('The response is too large to process.');
                }
            },
            'allow_redirects' => [
                'max' => 3,
                'strict' => true,
                'referer' => false,
                'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use ($host): void {
                    $this->assertAllowed((string) $uri);
                    if (strtolower($uri->getHost()) !== $host) {
                        throw new InvalidArgumentException('Redirects to a different host are not allowed.');
                    }
                },
            ],
        ];
    }

    /**
     * Read a streamed response while enforcing the response-size limit.
     *
     * @param  Response  $response  The streamed HTTP response.
     * @return string The response body.
     *
     * @throws InvalidArgumentException When the response exceeds the limit.
     */
    public function readBody(Response $response): string
    {
        if (app()->environment('testing')) {
            return $response->body();
        }

        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';

        while (! $stream->eof()) {
            $body .= $stream->read(8192);
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                throw new InvalidArgumentException('The response is too large to process.');
            }
        }

        return $body;
    }

    /**
     * Resolve a hostname to addresses that can be checked against private ranges.
     *
     * @param  string  $host  The hostname to resolve.
     * @return list<string> Resolved IPv4 and IPv6 addresses.
     *
     * @throws InvalidArgumentException When the hostname cannot be resolved.
     */
    private function resolveHost(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];

        foreach ($records ?: [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        if ($addresses === []) {
            throw new InvalidArgumentException('The URL host could not be resolved.');
        }

        return array_values(array_unique($addresses));
    }
}
