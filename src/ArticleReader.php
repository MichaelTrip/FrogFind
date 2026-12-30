<?php

declare(strict_types=1);

namespace FrogFind;

use Dom\Element;
use Dom\HTMLDocument;
use fivefilters\Readability\Readability;

final class ArticleReader
{
    /** @return array{string, string, list<string>} */
    public static function read(string $html, string $url, bool $inlineImages): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === 'wikipedia.org' || str_ends_with($host, '.wikipedia.org')) {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $article = $document->querySelector('#mw-content-text .mw-parser-output') ?? $document->querySelector('#mw-content-text, body.mw-parser-output');
            if ($article instanceof Element) {
                foreach ($article->querySelectorAll('.mw-editsection, .navbox, .vertical-navbox, .mw-empty-elt, .shortdescription, .mw-indicators, .sortkey, [hidden], [style*="display:none" i], [style*="display: none" i]') as $element) {
                    $element->remove();
                }
                foreach ($article->querySelectorAll('[id]') as $element) {
                    if (preg_match('/^mw[A-Za-z0-9_-]+$/D', $element->getAttribute('id') ?? '')) {
                        $element->removeAttribute('id');
                    }
                }
                $title = trim($document->querySelector('#firstHeading, h1')->textContent ?? '');
                if ($title === '') {
                    $title = trim($document->querySelector('title')->textContent ?? '');
                    $title = preg_replace('/\s+-\s+Wikipedia$/u', '', $title) ?? $title;
                }
                $images = [];
                $content = Html::sanitize($document->saveHtml($article), $url, $inlineImages, $images);
                return [$title ?: $url, $content, $images];
            }
        }

        $article = (new Readability(fixRelativeURLs: true, originalURL: $url, maxElemsToParse: 50000))->parse($html);
        $images = [];
        $content = $article->hasContent() ? Html::sanitize($article->content ?? '', $url, $inlineImages, $images) : '<p>No readable article was found.</p>';
        if ($article->image !== null) {
            try {
                $images[] = HttpClient::url($article->image, HttpClient::url($url))->toAsciiString();
            } catch (\RuntimeException) {
                // Ignore unusable lead image URLs.
            }
        }
        return [$article->title ?: $url, $content, array_values(array_unique($images))];
    }
}
