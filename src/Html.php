<?php

declare(strict_types=1);

namespace FrogFind;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use RuntimeException;

final class Html
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function clean(string $value): string
    {
        return strtr($value, ['‘' => "'", '’' => "'", '“' => '"', '”' => '"', '–' => '-']);
    }

    public static function link(string $path, string $parameter, string $value): string
    {
        return $path.'?'.$parameter.'='.rawurlencode($value);
    }

    /** @param list<string> $images */
    public static function sanitize(string $html, string $base, bool $inlineImages = false, array &$images = []): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        return self::children($document->body, $base, $inlineImages, $images);
    }

    private static function imageSource(Element $image, string $base): ?string
    {
        $sources = [];
        foreach (['data-src', 'data-original', 'data-lazy-src', 'src'] as $attribute) {
            $sources[] = trim($image->getAttribute($attribute) ?? '');
        }
        foreach (['data-srcset', 'srcset'] as $attribute) {
            $srcset = $image->getAttribute($attribute) ?? '';
            if (str_starts_with(trim($srcset), 'data:')) {
                continue;
            }
            foreach (explode(',', $srcset) as $candidate) {
                $sources[] = preg_split('/\s+/', trim($candidate))[0] ?? '';
            }
        }
        foreach ($sources as $source) {
            if ($source === '' || str_starts_with($source, '#')) {
                continue;
            }
            try {
                return HttpClient::url($source, HttpClient::url($base))->toAsciiString();
            } catch (RuntimeException) {
                continue;
            }
        }
        return null;
    }

    /** @param list<string> $images */
    private static function children(Node $node, string $base, bool $inlineImages, array &$images): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $html .= self::escape(self::clean($child->textContent));
            } elseif ($child instanceof Element) {
                $tag = strtolower($child->localName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'form'], true) || $child->hasAttribute('hidden')) {
                    continue;
                }
                if ($tag === 'img') {
                    $src = self::imageSource($child, $base);
                    if ($src === null) {
                        $html .= self::escape($child->getAttribute('alt') ?? '');
                        continue;
                    }
                    if (!in_array($src, $images, true)) {
                        $images[] = $src;
                    }
                    if ($inlineImages) {
                        $html .= '<a href="'.self::escape(self::link('/image.php', 'i', $src)).'"><img src="'.self::escape(self::link('/image_compressed.php', 'i', $src).'&size=inline').'" alt="'.self::escape($child->getAttribute('alt') ?? '').'"></a>';
                    } else {
                        $html .= '<a href="'.self::escape(self::link('/image.php', 'i', $src)).'">['.self::escape(($child->getAttribute('alt') ?: 'Image')).']</a>';
                    }
                    continue;
                }
                $content = self::children($child, $base, $inlineImages, $images);
                $id = $child->getAttribute('id') ?: $child->getAttribute('name');
                $anchor = $id !== null && $id !== '' ? '<a name="'.self::escape($id).'" id="'.self::escape($id).'"></a>' : '';
                if ($tag === 'a') {
                    $html .= $anchor;
                    if ($child->querySelector('img') !== null) {
                        $html .= $content;
                        continue;
                    }
                    $href = $child->getAttribute('href') ?? '';
                    if ($href === '') {
                        $html .= $content;
                        continue;
                    }
                    try {
                        $target = str_starts_with($href, '#') ? $href : self::link('/read.php', 'a', HttpClient::url($href, HttpClient::url($base))->toAsciiString());
                        $html .= '<a href="'.self::escape($target).'">'.$content.'</a>';
                    } catch (RuntimeException) {
                        $html .= $content;
                    }
                } elseif (in_array($tag, ['br', 'hr'], true)) {
                    $html .= '<'.$tag.'>';
                } elseif (in_array($tag, ['ol', 'ul', 'li', 'p', 'small', 'b', 'strong', 'i', 'em', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'div', 'section', 'figure', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'dl', 'dt', 'dd', 'sup', 'sub', 'code'], true)) {
                    $tag = match ($tag) {
                        'strong' => 'b',
                        'em' => 'i',
                        'section', 'figure' => 'div',
                        'figcaption' => 'p',
                        default => $tag,
                    };
                    $attributes = $tag === 'table' ? ' border="1" cellpadding="3" cellspacing="0"' : '';
                    if ($tag === 'table' && preg_match('/(?:^|\s)infobox(?:\s|$)/', $child->getAttribute('class') ?? '')) {
                        $attributes .= ' width="240" align="right"';
                    }
                    if (in_array($tag, ['td', 'th'], true)) {
                        $attributes .= ' valign="top"';
                        foreach (['colspan', 'rowspan'] as $attribute) {
                            $value = filter_var($child->getAttribute($attribute), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
                            if ($value !== false) {
                                $attributes .= ' '.$attribute.'="'.$value.'"';
                            }
                        }
                    }
                    if ($id !== null && $id !== '') {
                        $attributes .= ' id="'.self::escape($id).'"';
                    }
                    $html .= '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
                } else {
                    // Inline anchors must not be nested inside existing links.
                    $html .= $id !== null && $id !== '' && $child->closest('a') === null ? $anchor.$content : $content;
                }
            }
        }
        return $html;
    }

    public static function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }

    public static function start(string $title, bool $reader = false): void
    {
        self::headers();
        echo '<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 3.2 Final//EN">'."\n".'<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><title>'.self::escape($title).'</title>'.($reader ? '<link rel="stylesheet" href="/reader.css" type="text/css">' : '').'</head><body>';
    }

    public static function navigation(string $query = ''): void
    {
        echo '<form action="/" method="get"><a href="/"><font size="6" color="#008000">Frog</font><font size="6" color="#000000">Find!</font></a> Leap again: <input type="text" size="30" name="q" value="'.self::escape($query).'"><input type="submit" value="Ribbbit!"></form><hr>';
    }

    public static function footer(): void
    {
        echo '<hr><small><a href="/">FrogFind!</a> | <a href="/news/">News</a> | <a href="/weather/">Weather</a> | <a href="/about.php">About</a> | <a href="/options/">Options</a> | FrogFind fork v'.Config::VERSION.'</small>';
    }

    public static function end(): void
    {
        echo '</body></html>';
    }

    public static function error(string $message, int $status): never
    {
        http_response_code($status);
        self::start('FrogFind!');
        self::navigation();
        echo '<p>'.self::escape($message).'</p>';
        self::end();
        exit;
    }
}
