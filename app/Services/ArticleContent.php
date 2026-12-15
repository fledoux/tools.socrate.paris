<?php

namespace App\Services;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Support\Str;

class ArticleContent
{
    public const BLOCKS = '<!--article-blocks:v1-->';

    private const TAGS = [
        'p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'li',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'pre', 'code', 'strong', 'em',
        'b', 'i', 's', 'strike', 'del', 'u', 'mark', 'sub', 'sup', 'a', 'span',
    ];

    public static function render(?string $body): string
    {
        if (str_starts_with($body ?? '', self::BLOCKS)) {
            return self::clean(substr($body, strlen(self::BLOCKS)));
        }

        return self::clean(Str::markdown($body ?? '', [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 30,
            'max_delimiters_per_line' => 500,
        ]));
    }

    public static function forStorage(?string $body): ?string
    {
        if (! str_starts_with($body ?? '', self::BLOCKS)) {
            return $body;
        }

        return self::BLOCKS.self::render($body);
    }

    /** @return list<int> */
    public static function applicationLinks(?string $body): array
    {
        if (! str_starts_with($body ?? '', self::BLOCKS)) {
            return [];
        }

        $path = route('applications.open', ['application' => 'APPID'], false);
        $pattern = str_replace('APPID', '([0-9]+)', preg_quote($path, '~'));
        preg_match_all('~<a href="'.$pattern.'"~', $body, $matches);

        return array_map('intval', $matches[1]);
    }

    private static function validLink(string $href): bool
    {
        if (preg_match('/[\x00-\x20\\\\]/', $href)) {
            return false;
        }
        if (preg_match('~^(?:mailto:|/(?!/)|#)~i', $href)) {
            return true;
        }

        return (bool) preg_match('~^https?://~i', $href)
            && (bool) parse_url($href, PHP_URL_HOST)
            && parse_url($href, PHP_URL_USER) === null;
    }

    private static function clean(string $html): string
    {
        $document = HTMLDocument::createFromString('<!doctype html><body>'.$html, LIBXML_NOERROR, 'UTF-8');

        return self::children($document->body);
    }

    private static function children(Node $parent, int $depth = 0): string
    {
        if ($depth > 60) {
            return e($parent->textContent);
        }
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof Text) {
                $html .= e($node->textContent);

                continue;
            }
            if (! $node instanceof Element || $node->namespaceURI !== 'http://www.w3.org/1999/xhtml') {
                continue;
            }
            $tag = $node->localName;
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'template'], true)) {
                continue;
            }
            if (in_array($tag, ['br', 'hr'], true)) {
                $html .= '<'.$tag.'>';

                continue;
            }
            if ($tag === 'img') {
                $src = $node->getAttribute('src') ?? '';
                if (ArticleImages::isLocal($src)) {
                    $width = $node->getAttribute('width') ?? '';
                    $height = $node->getAttribute('height') ?? '';
                    $size = '';
                    if (ctype_digit($width) && ctype_digit($height)
                        && $width > 0 && $width <= 4096 && $height > 0 && $height <= 4096) {
                        $size = sprintf(' width="%d" height="%d" style="aspect-ratio:%d / %d"', $width, $height, $width, $height);
                    }
                    $html .= '<img src="'.e($src).'" alt="'.e($node->getAttribute('alt') ?? '').'"'.$size.' referrerpolicy="no-referrer">';
                }

                continue;
            }
            $content = self::children($node, $depth + 1);
            if (! in_array($tag, self::TAGS, true)) {
                $html .= $content;

                continue;
            }
            $attributes = '';
            if ($tag === 'table' && $node->getAttribute('data-width') === 'auto') {
                $attributes = ' data-width="auto"';
            }
            if ($tag === 'span') {
                $color = $node->getAttribute('data-color') ?? '';
                if (preg_match('/^#[a-f0-9]{6}$/iD', $color)) {
                    $attributes = ' data-color="'.$color.'" style="--article-color:'.$color.'"';
                }
            }
            if ($tag === 'a') {
                $href = trim($node->getAttribute('href') ?? '');
                if (! self::validLink($href)) {
                    $html .= $content;

                    continue;
                }
                $attributes = ' href="'.e($href).'" target="_blank" rel="noopener noreferrer"';
            }
            if ($tag === 'ol' && ctype_digit($node->getAttribute('start') ?? '')) {
                $attributes = ' start="'.(int) $node->getAttribute('start').'"';
            }
            $html .= '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
        }

        return $html;
    }
}
