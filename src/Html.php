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

    public static function sanitize(string $html, string $base, bool $inlineImages = false): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        return self::children($document->body, $base, $inlineImages);
    }

    private static function children(Node $node, string $base, bool $inlineImages): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $html .= self::escape(self::clean($child->textContent));
            } elseif ($child instanceof Element) {
                $tag = strtolower($child->localName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'form'], true)) {
                    continue;
                }
                $content = self::children($child, $base, $inlineImages);
                if ($tag === 'a') {
                    if ($inlineImages && $child->querySelector('img') !== null) {
                        $html .= $content;
                        continue;
                    }
                    try {
                        $href = HttpClient::url($child->getAttribute('href') ?? '', HttpClient::url($base));
                        $html .= '<a href="'.self::escape(self::link('/read.php', 'a', $href->toAsciiString())).'">'.$content.'</a>';
                    } catch (RuntimeException) {
                        $html .= $content;
                    }
                } elseif ($tag === 'img' && $inlineImages) {
                    try {
                        $src = HttpClient::url($child->getAttribute('src') ?? '', HttpClient::url($base))->toAsciiString();
                        $html .= '<a href="'.self::escape(self::link('/image.php', 'i', $src)).'"><img width="160" src="'.self::escape(self::link('/image_compressed.php', 'i', $src)).'" alt="'.self::escape($child->getAttribute('alt') ?? '').'"></a>';
                    } catch (RuntimeException) {
                        continue;
                    }
                } elseif ($tag === 'br') {
                    $html .= '<br>';
                } elseif (in_array($tag, ['ol', 'ul', 'li', 'p', 'small', 'b', 'strong', 'i', 'em', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre'], true)) {
                    $tag = match ($tag) {
                        'strong' => 'b',
                        'em' => 'i',
                        default => $tag,
                    };
                    $html .= '<'.$tag.'>'.$content.'</'.$tag.'>';
                } else {
                    $html .= $content;
                }
            }
        }
        return $html;
    }

    public static function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }

    public static function start(string $title): void
    {
        self::headers();
        echo '<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 2.0//EN">'."\n".'<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><title>'.self::escape($title).'</title></head><body>';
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
