<?php

declare(strict_types=1);

namespace FrogFind;

use PDO;
use RuntimeException;

final class Store
{
    public readonly PDO $db;
    public readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? Config::string('FROGFIND_DATA_DIR', dirname(__DIR__).'/data');
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Unable to create data directory');
        }
        $this->db = new PDO('sqlite:'.$this->directory.'/frogfind.sqlite', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('PRAGMA busy_timeout = 5000');
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->db->exec('CREATE TABLE IF NOT EXISTS limits (client TEXT, route TEXT, bucket INTEGER, hits INTEGER, PRIMARY KEY(client, route, bucket))');
        $this->db->exec('CREATE INDEX IF NOT EXISTS limits_bucket ON limits(bucket)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS search_cache (key TEXT PRIMARY KEY, html TEXT, created INTEGER)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS search_cache_created ON search_cache(created)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS upstream (id INTEGER PRIMARY KEY, next_request REAL NOT NULL, blocked_until INTEGER NOT NULL, failures INTEGER NOT NULL)');
        $this->db->exec('INSERT OR IGNORE INTO upstream VALUES (1, 0, 0, 0)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS searxng_state (id INTEGER PRIMARY KEY, next_request REAL NOT NULL, blocked_until INTEGER NOT NULL)');
        $this->db->exec('INSERT OR IGNORE INTO searxng_state VALUES (1, 0, 0)');
    }

    public function allow(string $client, string $route, int $limit, ?int $now = null): bool
    {
        if ($limit === 0) {
            return true;
        }
        $bucket = intdiv($now ?? time(), 60);
        $this->db->prepare('DELETE FROM limits WHERE bucket < ?')->execute([$bucket - 1]);
        $statement = $this->db->prepare('INSERT INTO limits VALUES (?, ?, ?, 1) ON CONFLICT(client, route, bucket) DO UPDATE SET hits = hits + 1 RETURNING hits');
        $statement->execute([hash('sha256', $client), $route, $bucket]);
        return (int) $statement->fetchColumn() <= $limit;
    }

    /** @param array<string, mixed> $server */
    public static function clientIp(array $server): string
    {
        $peer = (string) ($server['REMOTE_ADDR'] ?? '');
        $trusted = array_map('trim', explode(',', Config::string('FROGFIND_TRUSTED_PROXIES', '')));
        // Walk from the trusted proxy towards the first untrusted address.
        if (in_array($peer, $trusted, true) && isset($server['HTTP_X_FORWARDED_FOR'])) {
            $chain = array_reverse(array_map('trim', explode(',', (string) $server['HTTP_X_FORWARDED_FOR'])));
            foreach ($chain as $address) {
                if (!filter_var($address, FILTER_VALIDATE_IP)) {
                    break;
                }
                $peer = $address;
                if (!in_array($peer, $trusted, true)) {
                    break;
                }
            }
        }
        $packed = @inet_pton($peer);
        return $packed !== false ? (string) inet_ntop($packed) : 'unknown';
    }
}
