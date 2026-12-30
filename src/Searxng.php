<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;
use Throwable;

final class Searxng
{
    public function __construct(private readonly Store $store, private readonly HttpClient $http)
    {
    }

    private function cacheKey(string $query): string
    {
        return hash('sha256', 'searxng|'.Config::string('FROGFIND_SEARXNG_URL', '').'|'.$query);
    }

    public function cachedResults(string $query): ?string
    {
        $fetch = $this->store->db->prepare('SELECT html, created FROM search_cache WHERE key = ?');
        $fetch->execute([$this->cacheKey($query)]);
        $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
        if ($cached && $cached['created'] + Config::integer('FROGFIND_CACHE_TTL', 900) > time()) {
            return $cached['html'];
        }
        return null;
    }

    public function results(string $query): string
    {
        $key = $this->cacheKey($query);
        $db = $this->store->db;
        $fetch = $db->prepare('SELECT html, created FROM search_cache WHERE key = ?');
        $fetch->execute([$key]);
        $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
        $ttl = Config::integer('FROGFIND_CACHE_TTL', 900);
        if ($cached && $cached['created'] + $ttl > time()) {
            return $cached['html'];
        }
        $lock = fopen($this->store->directory.'/searxng.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('SearXNG is temporarily unavailable');
        }
        try {
            $deadline = microtime(true) + Config::integer('FROGFIND_HTTP_TIMEOUT', 15) + 2;
            while (!flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('SearXNG is busy');
                }
                usleep(50_000);
            }
            $fetch->execute([$key]);
            $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
            if ($cached && $cached['created'] + $ttl > time()) {
                return $cached['html'];
            }
            $state = $db->query('SELECT * FROM searxng_state WHERE id = 1')->fetch(\PDO::FETCH_ASSOC);
            if ($state['blocked_until'] > time()) {
                throw new RuntimeException('SearXNG is temporarily unavailable');
            }
            $wait = $state['next_request'] - microtime(true);
            if ($wait > 0) {
                if (microtime(true) + $wait > $deadline) {
                    throw new RuntimeException('SearXNG is busy');
                }
                usleep((int) ceil($wait * 1000000));
            }
            $db->prepare('UPDATE searxng_state SET next_request = ? WHERE id = 1')->execute([microtime(true) + Config::integer('FROGFIND_UPSTREAM_INTERVAL_MS', 1000) / 1000]);
            $delay = Config::integer('FROGFIND_BACKOFF_INITIAL', 60);
            try {
                $response = $this->http->getSearxng($query);
                if ($response->status !== 200) {
                    $retry = $response->headers['retry-after'] ?? '';
                    $delay = max($delay, ctype_digit($retry) ? (int) $retry : max(0, (int) strtotime($retry) - time()));
                    throw new RuntimeException('SearXNG returned HTTP '.$response->status);
                }
                $html = self::parse($response->body);
            } catch (Throwable $error) {
                $db->prepare('UPDATE searxng_state SET blocked_until = ? WHERE id = 1')->execute([time() + $delay]);
                error_log('FrogFind fallback: '.$error->getMessage());
                throw new RuntimeException('SearXNG is temporarily unavailable', previous: $error);
            }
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

    public static function parse(string $json): string
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data['results'] ?? null)) {
            throw new RuntimeException('Invalid SearXNG search response');
        }
        $output = '';
        foreach ($data['results'] as $result) {
            if (!is_array($result) || !is_string($result['url'] ?? null) || !is_string($result['title'] ?? null)) {
                continue;
            }
            try {
                $parsed = HttpClient::url($result['url']);
                $host = trim((string) $parsed->getAsciiHost(), '[]');
                if (!str_contains($host, '.') && !str_contains($host, ':')) {
                    continue;
                }
                if (filter_var($host, FILTER_VALIDATE_IP) && !HttpClient::isPublicIp($host)) {
                    continue;
                }
                $url = $parsed->toAsciiString();
            } catch (RuntimeException) {
                continue;
            }
            $description = is_string($result['content'] ?? null) ? $result['content'] : '';
            $output .= '<p><a href="'.Html::escape(Html::link('/read.php', 'a', $url)).'"><b>'.Html::escape(Html::clean(html_entity_decode(strip_tags($result['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8'))).'</b><br><font color="#008000" size="2">'.Html::escape($url).'</font></a><br>'.Html::escape(Html::clean(html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8'))).'</p><hr>';
        }
        if ($output === '' && !empty($data['unresponsive_engines'])) {
            throw new RuntimeException('SearXNG engines returned no results');
        }
        return '<p><small>Search results via SearXNG</small></p>'.($output ?: '<p>No results found.</p>');
    }
}
