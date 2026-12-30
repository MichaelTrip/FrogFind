<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;
use Throwable;

final class ResourceCache
{
    public function __construct(private readonly Store $store, private readonly HttpClient $http)
    {
        $store->db->exec('CREATE TABLE IF NOT EXISTS resource_cache (key TEXT PRIMARY KEY, body TEXT, created INTEGER)');
        $store->db->exec('CREATE INDEX IF NOT EXISTS resource_cache_created ON resource_cache(created)');
    }

    /** @param callable(string, string): string $parse */
    public function get(string $namespace, string $url, int $ttl, callable $parse): string
    {
        $key = hash('sha256', $namespace.'|'.$url);
        $db = $this->store->db;
        $fetch = $db->prepare('SELECT body, created FROM resource_cache WHERE key = ?');
        $fetch->execute([$key]);
        $cached = $fetch->fetch(\PDO::FETCH_ASSOC);
        if ($cached && $cached['created'] + $ttl > time()) {
            return $cached['body'];
        }
        try {
            $response = $this->http->get($url, 1_000_000);
            if ($response->status !== 200) {
                throw new RuntimeException('External service unavailable');
            }
            $body = $parse($response->body, $response->url);
            $db->prepare('INSERT INTO resource_cache VALUES (?, ?, ?) ON CONFLICT(key) DO UPDATE SET body = excluded.body, created = excluded.created')->execute([$key, $body, time()]);
            $db->prepare('DELETE FROM resource_cache WHERE created < ?')->execute([time() - 86400]);
            $db->exec('DELETE FROM resource_cache WHERE key IN (SELECT key FROM resource_cache ORDER BY created DESC LIMIT -1 OFFSET 1000)');
            return $body;
        } catch (Throwable $error) {
            if ($cached && $cached['created'] + 86400 > time()) {
                return $cached['body'];
            }
            throw new RuntimeException('External service unavailable', previous: $error);
        }
    }
}
