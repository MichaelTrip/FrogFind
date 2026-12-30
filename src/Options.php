<?php

declare(strict_types=1);

namespace FrogFind;

use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

final readonly class Options
{
    public function __construct(public bool $inlineImages = false, public int $pageBytes = 0, public int $fontSize = 4)
    {
    }

    /** @param array<string, mixed> $values */
    public static function from(array $values): self
    {
        $page = (int) (is_scalar($values['page'] ?? null) ? $values['page'] : 0);
        $font = (int) (is_scalar($values['font'] ?? null) ? $values['font'] : 4);
        return new self(($values['images'] ?? '') === '1', in_array($page, [0, 8000, 20000], true) ? $page : 0, in_array($font, [4, 5, 6], true) ? $font : 4);
    }

    public static function current(): self
    {
        $cookie = $_COOKIE['frogfind_options'] ?? '';
        $values = is_string($cookie) ? json_decode($cookie, true) : null;
        return self::from(is_array($values) ? $values : []);
    }

    public function save(): void
    {
        setcookie('frogfind_options', json_encode(['images' => $this->inlineImages ? '1' : '0', 'page' => $this->pageBytes, 'font' => $this->fontSize], JSON_THROW_ON_ERROR), [
            'expires' => time() + 31536000,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /** @return list<string> */
    public function pages(string $html): array
    {
        if ($this->pageBytes === 0 || strlen($html) <= $this->pageBytes) {
            return [$html];
        }
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $pages = [];
        $page = '';
        foreach ($document->body->childNodes as $node) {
            foreach (self::fragments($document, $node, $this->pageBytes) as $fragment) {
                if ($page !== '' && strlen($page.$fragment) > $this->pageBytes) {
                    $pages[] = $page;
                    $page = '';
                }
                $page .= $fragment;
            }
        }
        $pages[] = $page;
        return $pages;
    }

    /** @return list<string> */
    private static function fragments(HTMLDocument $document, Node $node, int $limit): array
    {
        $html = $document->saveHtml($node);
        if (strlen($html) <= $limit) {
            return [$html];
        }
        if ($node instanceof Text) {
            $remaining = $node->textContent;
            $parts = [];
            while ($remaining !== '') {
                $part = mb_strcut($remaining, 0, max(4, intdiv($limit, 6)), 'UTF-8');
                $parts[] = Html::escape($part);
                $remaining = substr($remaining, strlen($part));
            }
            return $parts;
        }
        $wrapper = $document->saveHtml($node->cloneNode(false));
        $end = strrpos($wrapper, '</');
        if ($end === false || strlen($wrapper) >= $limit - 32) {
            return self::fragments($document, $document->createTextNode($node->textContent), $limit);
        }
        $open = substr($wrapper, 0, $end);
        $close = substr($wrapper, $end);
        $parts = [];
        $inner = '';
        $budget = $limit - strlen($wrapper);
        foreach ($node->childNodes as $child) {
            foreach (self::fragments($document, $child, $budget) as $fragment) {
                if ($inner !== '' && strlen($inner.$fragment) > $budget) {
                    $parts[] = $open.$inner.$close;
                    $inner = '';
                }
                $inner .= $fragment;
            }
        }
        $parts[] = $open.$inner.$close;
        return $parts;
    }
}
