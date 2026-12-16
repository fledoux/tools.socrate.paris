<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Support\Facades\Cache;

class SiteIcon
{
    private const FORMATS = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon'];

    public function __construct(private PublicSite $site) {}

    /** @return array{type: string, body: string}|null */
    public function find(string $origin): ?array
    {
        if (! preg_match('~^https?://[a-z0-9.-]+(?::(?:80|443|8080|8443))?$~iD', $origin)) {
            return null;
        }

        $key = 'site-icon:'.hash('sha256', $origin);
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached ? ['type' => $cached['type'], 'body' => base64_decode($cached['data'])] : null;
        }

        $icon = $this->discover($origin);
        $value = $icon ? ['type' => $icon['type'], 'data' => base64_encode($icon['body'])] : [];
        Cache::put($key, $value, $icon ? now()->addDays(30) : now()->addMinutes(10));

        return $icon;
    }

    /** @return array{type: string, body: string}|null */
    private function discover(string $origin): ?array
    {
        $deadline = microtime(true) + 8;
        $links = $this->links($origin.'/');
        if (parse_url($origin, PHP_URL_HOST) === 'contacts.google.com') {
            // The public directory can redirect to sign-in before exposing its icons.
            $links['svg']['https://fonts.gstatic.com/s/i/productlogos/contacts_2022/v1/192px.svg'] = 192;
            $links['png']['https://www.gstatic.com/images/branding/product/2x/contacts_2022_48dp.png'] = 96;
            $links['png']['https://www.gstatic.com/images/branding/product/2x/contacts_48dp.png'] = 96;
        }

        $found = [];
        $visited = [];
        foreach (['svg', 'unknown', 'png', 'ico'] as $format) {
            $urls = $links[$format] ?? [];
            arsort($urls);
            $urls = array_slice($urls, 0, 3, true);
            if ($format !== 'unknown') {
                $urls[$origin.'/favicon.'.$format] = 0;
            }
            foreach (array_keys($urls) as $url) {
                if (isset($visited[$url]) || microtime(true) >= $deadline) {
                    continue;
                }
                $visited[$url] = true;
                $file = $this->site->fetch($url);
                if (! $file || ! ($actual = $this->format($file['body']))) {
                    continue;
                }
                $found[$actual] ??= ['type' => self::FORMATS[$actual], 'body' => $file['body']];
                if ($actual === 'svg' || $actual === $format) {
                    break;
                }
            }

            if (isset($found['svg']) || isset($found[$format])) {
                break;
            }
        }

        return $found['svg'] ?? $found['png'] ?? $found['ico'] ?? null;
    }

    /** @return array<string, array<string, int>> */
    private function links(string $url): array
    {
        $page = $this->site->fetch($url, page: true);
        $html = new DOMDocument;
        if (empty($page['body']) || ! @$html->loadHTML($page['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return [];
        }

        $base = $page['url'];
        $href = $html->getElementsByTagName('base')->item(0)?->getAttribute('href');
        if ($href) {
            $base = $this->site->resolve($base, $href) ?? $base;
        }

        $links = [];
        $manifest = null;
        foreach ($html->getElementsByTagName('link') as $link) {
            $rel = preg_split('/\s+/', strtolower($link->getAttribute('rel')));
            $href = $link->getAttribute('href');
            if (in_array('manifest', $rel, true)) {
                $manifest ??= $this->site->resolve($base, $href);
            } elseif (array_intersect(['icon', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'mask-icon'], $rel)) {
                $this->addLink($links, $base, $href, $link->getAttribute('type'), $link->getAttribute('sizes'));
            }
        }

        if ($manifest && ($file = $this->site->fetch($manifest))) {
            $icons = json_decode($file['body'], true, 16)['icons'] ?? [];
            foreach (is_array($icons) ? $icons : [] as $icon) {
                if (is_string($icon['src'] ?? null)) {
                    $this->addLink(
                        $links, $file['url'], $icon['src'],
                        is_string($icon['type'] ?? null) ? $icon['type'] : '',
                        is_string($icon['sizes'] ?? null) ? $icon['sizes'] : '',
                    );
                }
            }
        }

        return $links;
    }

    /** @param array<string, array<string, int>> $links */
    private function addLink(array &$links, string $base, string $href, string $type, string $sizes): void
    {
        $url = $this->site->resolve($base, $href);
        if (! $url) {
            return;
        }

        $format = match (strtolower($type)) {
            'image/svg+xml' => 'svg',
            'image/png' => 'png',
            'image/x-icon', 'image/vnd.microsoft.icon' => 'ico',
            default => strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)),
        };
        if (! isset(self::FORMATS[$format])) {
            $format = 'unknown';
        }
        preg_match_all('/(\d+)x\d+/i', $sizes, $matches);
        $links[$format][$url] = max(array_map('intval', $matches[1]) ?: [0]);
    }

    private function format(string $body): ?string
    {
        if (str_starts_with($body, "\x89PNG\r\n\x1a\n")) {
            $size = @getimagesizefromstring($body);

            return $size && max($size[0], $size[1]) <= 2048 && str_ends_with($body, "IEND\xae\x42\x60\x82")
                && (! function_exists('imagecreatefromstring') || @imagecreatefromstring($body)) ? 'png' : null;
        }
        if (str_starts_with($body, "\0\0\1\0") && strlen($body) > 22) {
            $entry = unpack('x4/vcount/x8/Vlength/Voffset', $body);

            return $entry['count'] && $entry['length'] && $entry['offset'] >= 22
                && strlen($body) >= $entry['offset'] + $entry['length'] ? 'ico' : null;
        }

        if (empty(trim($body)) || stripos($body, '<!DOCTYPE') !== false || stripos($body, '<?xml-stylesheet') !== false) {
            return null;
        }
        $svg = new DOMDocument;
        if (! @$svg->loadXML($body, LIBXML_NONET) || $svg->documentElement?->localName !== 'svg'
            || $svg->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
            return null;
        }
        foreach ($svg->getElementsByTagName('*') as $node) {
            if (in_array(strtolower($node->localName), ['script', 'foreignobject'], true)) {
                return null;
            }
            foreach ($node->attributes as $attribute) {
                if (str_starts_with(strtolower($attribute->localName), 'on')) {
                    return null;
                }
            }
        }

        return 'svg';
    }
}
