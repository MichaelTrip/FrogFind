<?php

declare(strict_types=1);

namespace FrogFind;

use Dom\HTMLDocument;
use RuntimeException;
use Throwable;

final class Search
{
    public function __construct(private readonly Store $store, private readonly HttpClient $http)
    {
    }

    public function results(string $query): string
    {
        try {
            return $this->duckDuckGoResults($query);
        } catch (RuntimeException $error) {
            if (Config::string('FROGFIND_SEARXNG_URL', '') === '') {
                throw $error;
            }
            return (new Searxng($this->store, $this->http))->results($query);
        }
    }

    private function duckDuckGoResults(string $query): string
    {
        $key = hash('sha256', $query);
        $db = $this->store->db;
        $fetch = $db->prepare('SELECT html, created FROM search_cache WHERE key = ?');
        $fetch->execute([$key]);
        $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
        $ttl = Config::integer('FROGFIND_CACHE_TTL', 900);
        if ($cached && $cached['created'] + $ttl > time()) {
            return $cached['html'];
        }
        if (Config::string('FROGFIND_SEARXNG_URL', '') !== '') {
            $fallback = (new Searxng($this->store, $this->http))->cachedResults($query);
            if ($fallback !== null) {
                return $fallback;
            }
        }
        $lock = fopen($this->store->directory.'/search.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Search temporarily unavailable');
        }
        try {
            // Bound queued workers; concurrent identical searches recheck the cache.
            $deadline = microtime(true) + Config::integer('FROGFIND_HTTP_TIMEOUT', 15) + 2;
            while (!flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Search is busy. Please try again shortly.');
                }
                usleep(50_000);
            }
            $fetch->execute([$key]);
            $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
            if ($cached && $cached['created'] + $ttl > time()) {
                return $cached['html'];
            }
            $state = $db->query('SELECT * FROM upstream WHERE id = 1')->fetch(\PDO::FETCH_ASSOC);
            if ($state['blocked_until'] > time()) {
                throw new RuntimeException('Search is temporarily busy. Please try again shortly.');
            }
            $interval = Config::integer('FROGFIND_UPSTREAM_INTERVAL_MS', 1000);
            $wait = $state['next_request'] - microtime(true);
            if ($wait > 0) {
                if (microtime(true) + $wait > $deadline) {
                    throw new RuntimeException('Search is busy. Please try again shortly.');
                }
                usleep((int) ceil($wait * 1000000));
            }
            $db->prepare('UPDATE upstream SET next_request = ? WHERE id = 1')->execute([microtime(true) + $interval / 1000]);
            try {
                $response = $this->http->get('https://html.duckduckgo.com/html?q='.rawurlencode($query), 2_000_000);
                if (in_array($response->status, [202, 403, 429, 503], true) || self::blocked($response->body)) {
                    $failures = min(16, (int) $state['failures'] + 1);
                    $delay = min(Config::integer('FROGFIND_BACKOFF_MAX', 1800), Config::integer('FROGFIND_BACKOFF_INITIAL', 60) * 2 ** ($failures - 1));
                    $retry = $response->headers['retry-after'] ?? '';
                    $delay = max($delay, ctype_digit($retry) ? (int) $retry : max(0, (int) strtotime($retry) - time()));
                    $db->prepare('UPDATE upstream SET failures = ?, blocked_until = ? WHERE id = 1')->execute([$failures, time() + $delay]);
                    throw new RuntimeException('DuckDuckGo declined the request (HTTP '.$response->status.'); back-off: '.$delay.' seconds');
                }
                if ($response->status !== 200) {
                    throw new RuntimeException('DuckDuckGo returned HTTP '.$response->status);
                }
                $html = self::parse($response->body);
            } catch (Throwable $error) {
                // Transport and parser failures also need a brief cooldown.
                $db->prepare('UPDATE upstream SET blocked_until = ? WHERE id = 1 AND blocked_until <= ?')->execute([time() + Config::integer('FROGFIND_BACKOFF_INITIAL', 60), time()]);
                error_log('FrogFind search: '.$error->getMessage());
                throw new RuntimeException('Search provider is temporarily unavailable', previous: $error);
            }
            $db->exec('UPDATE upstream SET failures = 0, blocked_until = 0 WHERE id = 1');
            $db->prepare('INSERT INTO search_cache VALUES (?, ?, ?) ON CONFLICT(key) DO UPDATE SET html = excluded.html, created = excluded.created')->execute([$key, $html, time()]);
            $db->prepare('DELETE FROM search_cache WHERE created < ?')->execute([time() - max($ttl, 86400)]);
            $db->exec('DELETE FROM search_cache WHERE key IN (SELECT key FROM search_cache ORDER BY created DESC LIMIT -1 OFFSET 10000)');
            return $html;
        } catch (RuntimeException $error) {
            if ($cached && $cached['created'] + max($ttl, 86400) >= time()) {
                return '<p>Showing cached search results.</p>'.$cached['html'];
            }
            throw $error;
        } finally {
            fclose($lock);
        }
    }

    public static function blocked(string $html): bool
    {
        return stripos($html, 'anomaly-modal') !== false || stripos($html, 'anomaly.js') !== false;
    }

    public static function parse(string $html): string
    {
        if (trim($html) === '') {
            throw new RuntimeException('Empty search response');
        }
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $output = '';
        foreach ($document->querySelectorAll('.result') as $result) {
            if ($result->querySelector('.badge--ad, .result__badge--ad') !== null || $result->classList->contains('result--ad')) {
                continue;
            }
            $link = $result->querySelector('.result__a');
            if ($link === null) {
                continue;
            }
            try {
                $url = HttpClient::url($link->getAttribute('href') ?? '', HttpClient::url('https://html.duckduckgo.com/'));
                if (in_array($url->getAsciiHost(), ['duckduckgo.com', 'html.duckduckgo.com'], true) && $url->getPath() === '/l/') {
                    parse_str($url->getQuery() ?? '', $params);
                    $url = HttpClient::url(is_string($params['uddg'] ?? null) ? $params['uddg'] : '');
                }
            } catch (RuntimeException) {
                continue;
            }
            $output .= '<p><a href="'.Html::escape(Html::link('/read.php', 'a', $url->toAsciiString())).'"><b>'.Html::escape(Html::clean($link->textContent)).'</b><br><font color="#008000" size="2">'.Html::escape(trim($result->querySelector('.result__url')->textContent ?? '')).'</font></a><br>'.Html::escape(Html::clean($result->querySelector('.result__snippet')->textContent ?? '')).'</p><hr>';
        }
        if ($output === '' && $document->querySelector('.no-results, .result--no-result') === null) {
            throw new RuntimeException('Unrecognized search response');
        }
        return $output ?: '<p>No results found.</p>';
    }
}
