<?php

namespace App\Services;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class PublicSite
{
    private const MAX_BYTES = 524288;

    /** @var array<string, string|null> */
    private array $addresses = [];

    public function resolve(string $base, string $reference): ?string
    {
        if (trim($reference) === '' || strlen($reference) > 2048 || str_contains($reference, '\\')) {
            return null;
        }

        try {
            $uri = UriResolver::resolve(new Uri($base), new Uri(trim($reference)))->withFragment('');
        } catch (InvalidArgumentException) {
            return null;
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getUserInfo() !== ''
            || ! in_array($uri->getPort(), [null, 8080, 8443], true)
            || (str_starts_with($base, 'https:') && $uri->getScheme() !== 'https')) {
            return null;
        }

        return (string) $uri;
    }

    /** @return array{url: string, body: string}|null */
    public function fetch(string $url, bool $page = false): ?array
    {
        if (! extension_loaded('curl') || ! ($url = $this->resolve('', $url))) {
            return null;
        }

        for ($hop = 0; $hop <= 2; $hop++) {
            $uri = new Uri($url);
            $host = $uri->getHost();
            $address = $this->address($host);
            if ($address === null) {
                return null;
            }

            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
            try {
                // Pin each hop to the public address we checked, including after a redirect.
                $response = Http::withoutRedirecting()->setHandler(new CurlHandler)->connectTimeout(1)->timeout(2)->withOptions([
                    'proxy' => ['no' => '*'],
                    'decode_content' => false,
                    'progress' => static fn (int $total, int $received): bool => max($total, $received) > self::MAX_BYTES,
                    'curl' => [
                        CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"],
                        CURLOPT_FRESH_CONNECT => true,
                    ],
                ])->get($url);
            } catch (ConnectionException|GuzzleException|InvalidArgumentException) {
                return null;
            }

            if ($response->ok()) {
                $body = $response->body();

                return strlen($body) <= self::MAX_BYTES ? compact('url', 'body') : null;
            }

            $next = $this->resolve($url, $response->header('Location') ?? '');
            if (! $response->redirect() || ! $next) {
                return null;
            }
            if ($page && preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', parse_url($next, PHP_URL_HOST))) {
                return null;
            }
            $url = $next;
        }

        return null;
    }

    private function address(string $host): ?string
    {
        if (array_key_exists($host, $this->addresses)) {
            return $this->addresses[$host];
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $address = $host;
        } elseif (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && preg_match('/\.[a-z]{2,}$/D', $host)) {
            $address = gethostbynamel($host)[0] ?? null;
        } else {
            return null;
        }

        return $this->addresses[$host] = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) ?: null;
    }
}
