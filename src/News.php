<?php

declare(strict_types=1);

namespace FrogFind;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

final class News
{
    /** @return list<string> */
    public static function feeds(): array
    {
        $feeds = json_decode(Config::string('FROGFIND_NEWS_FEEDS', '[]'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($feeds) || !array_is_list($feeds) || count($feeds) > 10) {
            throw new RuntimeException('Expected a JSON array with up to 10 feed URLs');
        }
        foreach ($feeds as $feed) {
            if (!is_string($feed)) {
                throw new RuntimeException('Invalid feed URL');
            }
            HttpClient::url($feed);
        }
        return $feeds;
    }

    public static function parse(string $xml, string $url): string
    {
        $document = new DOMDocument();
        if (stripos($xml, '<!DOCTYPE') !== false || !@$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            throw new RuntimeException('Invalid RSS or Atom feed');
        }
        $xpath = new DOMXPath($document);
        $title = $xpath->evaluate('string((/*[local-name()="rss"]/*[local-name()="channel"]/*[local-name()="title"] | /*[local-name()="feed"]/*[local-name()="title"])[1])');
        $items = $xpath->query('//*[local-name()="item" or local-name()="entry"]');
        if ($items === false || $document->documentElement === null || !in_array($document->documentElement->localName, ['rss', 'feed', 'RDF'], true)) {
            throw new RuntimeException('Unsupported feed');
        }
        $output = '<h2>'.Html::escape((string) ($title ?: parse_url($url, PHP_URL_HOST))).'</h2><ul>';
        $count = 0;
        foreach ($items as $item) {
            if (!$item instanceof DOMElement || $count >= 20) {
                continue;
            }
            $headline = (string) $xpath->evaluate('string(./*[local-name()="title"][1])', $item);
            $link = (string) $xpath->evaluate('string(./*[local-name()="link" and (not(@rel) or @rel="alternate")]/@href)', $item);
            if ($link === '') {
                $link = (string) $xpath->evaluate('string(./*[local-name()="link"][1])', $item);
            }
            try {
                $target = HttpClient::url(trim($link), HttpClient::url($url))->toAsciiString();
            } catch (RuntimeException) {
                continue;
            }
            if ($headline === '' || $link === '') {
                continue;
            }
            $output .= '<li><a href="'.Html::escape(Html::link('/read.php', 'a', $target)).'">'.Html::escape(Html::clean($headline)).'</a></li>';
            $count++;
        }
        return $output.'</ul>';
    }
}
