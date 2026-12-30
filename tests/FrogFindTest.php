<?php

declare(strict_types=1);

use FrogFind\ArticleReader;
use FrogFind\Config;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\HttpResponse;
use FrogFind\Image;
use FrogFind\News;
use FrogFind\Options;
use FrogFind\ResourceCache;
use FrogFind\RetroBrowser;
use FrogFind\Search;
use FrogFind\Store;
use FrogFind\Weather;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__).'/vendor/autoload.php';

final class FrogFindTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/frogfind-test-'.bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
        putenv('FROGFIND_USER_AGENTS');
        putenv('FROGFIND_TRUSTED_PROXIES');
        putenv('FROGFIND_SEARXNG_URL');
        putenv('FROGFIND_RETRO_ALLOW_AGENTS');
    }

    public function testRetroBrowserAccess(): void
    {
        $classic = [
            'Mozilla/1.1N (Macintosh; I; 68K)',
            'Mozilla/2.0 (Macintosh; I; PPC)',
            'Mozilla/4.0 (compatible; MSIE 6.0; Windows 98)',
            'Mozilla/5.0 (Windows; U; Win98; en-US; rv:1.0.2) Gecko/20030208 Netscape/7.02',
            'Mozilla/5.0 (Windows; U; Win98; en-US) Gecko/20011019 Netscape6/6.2',
            'Opera/9.80 (Windows NT 5.1; U; en) Presto/2.12.388 Version/12.16',
            'Mozilla/5.0 (Macintosh; PPC Mac OS X 10_5_8) AppleWebKit/533.21.1 Version/5.0.6 Safari/533.21.1',
            'Mozilla/5.0 (Macintosh; U; PPC Mac OS X) AppleWebKit/125.5 Safari/125.9',
            'Mozilla/5.0 (Windows NT 5.1; rv:52.0) Gecko/20100101 Firefox/52.0',
            'Mozilla/5.0 (Windows NT 5.1) AppleWebKit/537.36 Chrome/49.0.2623.112 Safari/537.36',
            'Mozilla/5.0 (Macintosh; PPC Mac OS X 10_5_8) iCab/4.9',
            'IBrowse/2.5 (AmigaOS 3.9)',
            'Voyager/2.95 (AmigaOS 3.1)',
            'Lynx/2.9.2 libwww-FM/2.14',
            'NetSurf/3.11 (RISC OS)',
            'AWeb/3.5.09',
        ];
        foreach ($classic as $agent) {
            self::assertTrue(RetroBrowser::allows($agent), $agent);
        }
        $modern = [
            '',
            'curl/8.14.1',
            'Unknown Browser/1.0',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0.0.0 Safari/537.36',
            'Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/26.1 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/143.0.0.0 Safari/537.36 Edg/143.0.0.0',
            'Mozilla/4.0 (compatible; MSIE 10.0; Windows NT 6.1)',
            'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 10.0)',
            'Mozilla/5.0 (Android 13) Chrome/49.0 Safari/537.36',
            'Mozilla/4.0 (compatible; Googlebot/2.1)',
            'Opera/9.80 (Windows NT 6.1) Version/15.0',
        ];
        foreach ($modern as $agent) {
            self::assertFalse(RetroBrowser::allows($agent), $agent);
        }
        putenv('FROGFIND_RETRO_ALLOW_AGENTS=["Custom Vintage Browser/1.0"]');
        self::assertTrue(RetroBrowser::allows('Custom Vintage Browser/1.0', RetroBrowser::extraAgents()));
        self::assertFalse(RetroBrowser::allows('Custom Vintage Browser/1.1', RetroBrowser::extraAgents()));
    }

    public function testConfiguredAgents(): void
    {
        self::assertGreaterThan(1, count(Config::userAgents()));
        putenv('FROGFIND_USER_AGENTS=["Agent A","Agent B"]');
        self::assertSame(['Agent A', 'Agent B'], Config::userAgents());
        self::assertContains(Config::randomUserAgent(), ['Agent A', 'Agent B']);
        putenv('FROGFIND_USER_AGENTS=["Only Agent"]');
        self::assertSame('Only Agent', Config::randomUserAgent());
    }

    public function testInvalidAgent(): void
    {
        putenv('FROGFIND_USER_AGENTS=["Bad\\nAgent"]');
        $this->expectException(RuntimeException::class);
        Config::userAgents();
    }

    public function testPublicAddresses(): void
    {
        foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', '100.64.0.1', '::1', '::ffff:127.0.0.1', 'fc00::1', '224.0.0.1', '2002:7f00:1::'] as $ip) {
            self::assertFalse(HttpClient::isPublicIp($ip), $ip);
        }
        self::assertTrue(HttpClient::isPublicIp('8.8.8.8'));
        self::assertTrue(HttpClient::isPublicIp('2606:4700:4700::1111'));
        self::assertSame('127.0.0.1', HttpClient::url('http://2130706433')->getAsciiHost());
        $this->expectException(RuntimeException::class);
        (new HttpClient())->get('http://2130706433');
    }

    public function testInvalidUrl(): void
    {
        $this->expectException(RuntimeException::class);
        HttpClient::url('http://0@example.com/');
    }

    public function testRateLimitAndProxy(): void
    {
        $store = new Store($this->directory);
        self::assertTrue($store->allow('client', 'search', 1, 120));
        self::assertFalse((new Store($this->directory))->allow('client', 'search', 1, 120));
        self::assertTrue($store->allow('client', 'image', 1, 120));
        self::assertTrue($store->allow('client', 'search', 1, 180));
        self::assertSame('10.0.0.1', Store::clientIp(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8']));
        putenv('FROGFIND_TRUSTED_PROXIES=10.0.0.1');
        self::assertSame('8.8.8.8', Store::clientIp(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 8.8.8.8']));
    }

    private function fixture(): string
    {
        return '<div class="result"><a class="result__a" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fexample.com%2F%3Fa%3D1%26b%3D2">A &amp; B</a><a class="result__url">example.com</a><a class="result__snippet">A snippet</a></div><div class="result result--ad"><a class="result__a" href="https://ads.example">Ad</a></div>';
    }

    public function testSearchParserAndCache(): void
    {
        $store = new Store($this->directory);
        $http = $this->createMock(HttpClient::class);
        $http->expects(self::once())->method('get')->willReturn(new HttpResponse(200, [], $this->fixture(), 'https://html.duckduckgo.com/'));
        $search = new Search($store, $http);
        $first = $search->results('frog');
        self::assertStringContainsString('https%3A%2F%2Fexample.com%2F%3Fa%3D1%26b%3D2', $first);
        self::assertStringContainsString('A &amp; B', $first);
        self::assertStringNotContainsString('ads.example', $first);
        self::assertSame($first, $search->results('frog'));
    }

    public function testBackoffAndStaleCache(): void
    {
        $store = new Store($this->directory);
        $store->db->prepare('INSERT INTO search_cache VALUES (?, ?, ?)')->execute([hash('sha256', 'frog'), '<p>Old result</p>', time() - 1000]);
        $http = $this->createMock(HttpClient::class);
        $http->expects(self::once())->method('get')->willReturn(new HttpResponse(429, ['retry-after' => '120'], '', 'https://html.duckduckgo.com/'));
        $search = new Search($store, $http);
        self::assertStringContainsString('Old result', $search->results('frog'));
        self::assertGreaterThanOrEqual(time() + 119, (int) $store->db->query('SELECT blocked_until FROM upstream')->fetchColumn());
        self::assertStringContainsString('Old result', $search->results('frog'));
    }

    public function testSearxngFallbackAndCache(): void
    {
        putenv('FROGFIND_SEARXNG_URL=http://searxng:8080');
        $store = new Store($this->directory);
        $http = $this->createMock(HttpClient::class);
        $http->expects(self::once())->method('get')->willReturn(new HttpResponse(202, [], '<form class="anomaly-modal"></form>', 'https://html.duckduckgo.com/'));
        $http->expects(self::once())->method('getSearxng')->with('frog')->willReturn(new HttpResponse(200, [], '{"results":[{"url":"https://example.com/","title":"Frog &amp; Friend","content":"<b>Safe snippet</b>"},{"url":"javascript:evil()","title":"Unsafe"},{"url":"http://url/?invalid","title":"Invalid link"}]}', 'http://searxng:8080/search'));
        $search = new Search($store, $http);
        $results = $search->results('frog');
        self::assertStringContainsString('SearXNG', $results);
        self::assertStringContainsString('Frog &amp; Friend', $results);
        self::assertStringContainsString('/read.php?a=https%3A%2F%2Fexample.com%2F', $results);
        self::assertStringNotContainsString('javascript:', $results);
        self::assertStringNotContainsString('Invalid link', $results);
        $store->db->exec('UPDATE upstream SET blocked_until = 0 WHERE id = 1');
        self::assertSame($results, $search->results('frog'));
    }

    public function testResourceCacheAndBlockDetection(): void
    {
        $store = new Store($this->directory);
        $http = $this->createMock(HttpClient::class);
        $http->expects(self::exactly(2))->method('get')->willReturn(new HttpResponse(200, [], 'payload', 'https://example.com/'));
        $cache = new ResourceCache($store, $http);
        $url = 'https://example.com/';
        self::assertSame('one payload', $cache->get('one', $url, 900, static fn (string $body): string => 'one '.$body));
        self::assertSame('one payload', $cache->get('one', $url, 900, static fn (string $body): string => 'wrong '.$body));
        self::assertSame('two payload', $cache->get('two', $url, 900, static fn (string $body): string => 'two '.$body));
        self::assertTrue(Search::blocked('<form class="anomaly-modal"></form>'));
        self::assertFalse(Search::blocked($this->fixture()));
    }

    public function testSanitization(): void
    {
        $html = Html::sanitize('<p onclick="evil()">Hello <a href="../page?q=1&amp;a=2">link</a><a href="javascript:evil()">bad</a><script>evil()</script><img src="https://example.com/image.jpg" onerror="evil()"></p>', 'https://example.com/path/article', true);
        self::assertStringNotContainsString('evil()', $html);
        self::assertStringContainsString('/read.php?a=https%3A%2F%2Fexample.com%2Fpage%3Fq%3D1%26a%3D2', $html);
        self::assertStringContainsString('/image_compressed.php?i=', $html);
    }

    public function testWikipediaArticleAndImageSources(): void
    {
        $fixture = '<html><head><title>Frog - Wikipedia</title></head><body><h1 id="firstHeading">Frog</h1><div id="mw-content-text"><div class="mw-parser-output"><table class="infobox"><tr><th colspan="2">Frog</th></tr><tr><td><a href="/wiki/File:Frog.jpg"><img src="//upload.wikimedia.org/frog.jpg" width="220"></a></td><td>Amphibian</td></tr></table><p>Frogs live near water.<span style="display: none">Hidden metadata</span><sup><a href="#cite_note-1">[1]</a></sup></p><h2 id="Habitat">Habitat<span class="mw-editsection">edit</span></h2><figure><img src="data:image/gif;base64,abc" data-src="/pond.png"><figcaption>A pond</figcaption></figure><img srcset="/small.jpg 1x, /large.jpg 2x"><ol><li id="cite_note-1">Reference</li></ol><div class="navbox">Navigation</div></div></div></body></html>';
        [$title, $html, $images] = ArticleReader::read($fixture, 'https://en.wikipedia.org/wiki/Frog', true);
        self::assertSame('Frog', $title);
        self::assertSame(['https://upload.wikimedia.org/frog.jpg', 'https://en.wikipedia.org/pond.png', 'https://en.wikipedia.org/small.jpg'], $images);
        self::assertStringContainsString('<table border="1" cellpadding="3" cellspacing="0" width="240" align="right">', $html);
        self::assertStringContainsString('<th valign="top" colspan="2">Frog</th>', $html);
        self::assertStringContainsString('<h2 id="Habitat">Habitat</h2>', $html);
        self::assertStringContainsString('<p>A pond</p>', $html);
        self::assertStringContainsString('href="#cite_note-1"', $html);
        self::assertStringContainsString('size=inline', $html);
        self::assertStringNotContainsString('width="160"', $html);
        self::assertStringNotContainsString('Navigation', $html);
        self::assertStringNotContainsString('Hidden metadata', $html);
        [, $links, $linkedImages] = ArticleReader::read($fixture, 'https://en.wikipedia.org/wiki/Frog', false);
        self::assertSame($images, $linkedImages);
        self::assertStringContainsString('/image.php?i=', $links);
        self::assertStringNotContainsString('<img', $links);
    }

    public function testArticleAndImage(): void
    {
        $article = (new fivefilters\Readability\Readability(fixRelativeURLs: true, originalURL: 'https://example.com/path/article'))->parse('<html><head><title>Test article</title></head><body><article><h1>Test article</h1><p>'.str_repeat('This is a paragraph describing an interesting story. ', 30).'</p></article></body></html>');
        self::assertTrue($article->hasContent());
        self::assertStringContainsString('interesting story', Html::sanitize($article->content ?? '', 'https://example.com/'));
        $source = imagecreatetruecolor(400, 400);
        ob_start();
        imagepng($source);
        $bytes = ob_get_clean();
        [$type, $result] = Image::resize($bytes);
        self::assertSame('png', $type);
        self::assertSame(200, imagesx($result));
        self::assertSame(200, imagesy($result));
        [$type, $result] = Image::resize($bytes, true);
        self::assertSame('png', $type);
        self::assertSame(120, imagesx($result));
        self::assertSame(120, imagesy($result));
        $source = imagecreatetruecolor(400, 100);
        ob_start();
        imagegif($source);
        $bytes = ob_get_clean();
        [$type, $result] = Image::resize($bytes, true);
        self::assertSame('png', $type);
        self::assertSame(160, imagesx($result));
        self::assertSame(40, imagesy($result));
    }

    public function testNewsWeatherAndOptions(): void
    {
        $html = News::parse('<rss><channel><title>News</title><item><title>A &amp; B</title><link>https://example.com/article</link></item></channel></rss>', 'https://example.com/feed');
        self::assertStringContainsString('A &amp; B', $html);
        self::assertStringContainsString('/read.php?a=', $html);
        $html = Weather::render(['current' => ['temperature_2m' => 12, 'weather_code' => 0], 'daily' => ['time' => ['2026-01-01'], 'weather_code' => [0]]], 'Test City');
        self::assertStringContainsString('12 &deg;C', $html);
        self::assertSame(['country' => 'The Netherlands'], Weather::matchLocation([['country' => 'United States'], ['country' => 'The Netherlands']], 'netherlands'));
        self::assertTrue(Options::from([])->inlineImages);
        self::assertFalse(Options::from(['images' => '0'])->inlineImages);
        $options = Options::from(['images' => '1', 'page' => 8000, 'font' => 6]);
        self::assertTrue($options->inlineImages);
        self::assertSame(6, $options->fontSize);
        $pages = $options->pages('<p>'.str_repeat('Hello &amp; frogs. ', 2000).'</p>');
        self::assertGreaterThan(1, count($pages));
        foreach ($pages as $page) {
            self::assertLessThanOrEqual(8000, strlen($page));
        }
    }
}
