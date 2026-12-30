<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;
use Uri\WhatWg\Url;

class HttpClient
{
    public static function url(string $input, ?Url $base = null): Url
    {
        if (strlen($input) > 8192 || preg_match('/[\x00-\x20\x7f\\\\]/', $input)) {
            throw new RuntimeException('Invalid URL');
        }
        $url = Url::parse($input, $base);
        if ($url === null || !in_array($url->getScheme(), ['http', 'https'], true)
            || !$url->getAsciiHost() || ($url->getUsername() ?? '') !== '' || ($url->getPassword() ?? '') !== ''
            || !in_array($url->getPort(), [null, 80, 443], true)) {
            throw new RuntimeException('Invalid HTTP URL');
        }
        return $url;
    }

    public static function isPublicIp(string $ip): bool
    {
        // IPv4-mapped IPv6 addresses must be checked as IPv4.
        $packed = inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $ip = (string) inet_ntop(substr($packed, 12));
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }
        // Multicast, IPv4-compatible, IPv4 translation and tunneling ranges are not Internet origins.
        $bytes = inet_pton($ip);
        if ($bytes === false) {
            return false;
        }
        if (strlen($bytes) === 4) {
            return ord($bytes[0]) < 224;
        }
        return (ord($bytes[0]) & 0xe0) === 0x20 && !str_starts_with($bytes, "\x20\x02") && !str_starts_with($bytes, "\x20\x01\x00\x00");
    }

    /** @return list<string> */
    private function addresses(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses = [$host];
        } else {
            // Require a public DNS name, avoiding search domains and local hostnames.
            if (!str_contains($host, '.') || str_ends_with(strtolower($host), '.local')) {
                throw new RuntimeException('Non-public hostname');
            }
            $records = @dns_get_record(rtrim($host, '.').'.', DNS_A | DNS_AAAA);
            $addresses = [];
            foreach ($records ?: [] as $record) {
                if (isset($record['ip'])) {
                    $addresses[] = $record['ip'];
                }
                if (isset($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }
        if ($addresses === []) {
            throw new RuntimeException('Unable to resolve hostname');
        }
        foreach ($addresses as $address) {
            if (!self::isPublicIp($address)) {
                throw new RuntimeException('Non-public destination');
            }
        }
        return $addresses;
    }

    public function get(string $input, int $maxBytes = 8_000_000): HttpResponse
    {
        return $this->request(self::url($input), $maxBytes, true);
    }

    public function getSearxng(string $query): HttpResponse
    {
        $base = Config::string('FROGFIND_SEARXNG_URL', '');
        $url = Url::parse($base);
        if ($url === null || !in_array($url->getScheme(), ['http', 'https'], true)
            || !$url->getAsciiHost() || ($url->getUsername() ?? '') !== '' || ($url->getPassword() ?? '') !== ''
            || $url->getQuery() !== null || $url->getFragment() !== null) {
            throw new RuntimeException('Invalid SearXNG endpoint');
        }
        // Only this server-configured endpoint can access the private Docker network.
        // Query text is encoded and redirects are never followed.
        $url = $url->withPath(rtrim($url->getPath(), '/').'/search')
            ->withQuery(http_build_query(['q' => $query, 'format' => 'json', 'categories' => 'general']));
        return $this->request($url, 2_000_000, false);
    }

    private function request(Url $url, int $maxBytes, bool $public): HttpResponse
    {
        $agent = Config::randomUserAgent();
        $deadline = microtime(true) + Config::integer('FROGFIND_HTTP_TIMEOUT', 15);
        for ($hop = 0; $hop <= 5; $hop++) {
            $host = (string) $url->getAsciiHost();
            $port = $url->getPort() ?? ($url->getScheme() === 'https' ? 443 : 80);
            $addresses = $public ? $this->addresses($host) : [];
            $remaining = (int) (($deadline - microtime(true)) * 1000);
            if ($remaining <= 0) {
                throw new RuntimeException('Request timed out');
            }
            $body = '';
            $headers = [];
            $curl = curl_init($url->withFragment(null)->toAsciiString());
            $options = [
                CURLOPT_PROTOCOLS_STR => 'http,https',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_USERAGENT => $agent,
                CURLOPT_ENCODING => '',
                CURLOPT_CONNECTTIMEOUT_MS => min($remaining, Config::integer('FROGFIND_CONNECT_TIMEOUT', 5) * 1000),
                CURLOPT_TIMEOUT_MS => $remaining,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                    if (str_starts_with($line, 'HTTP/')) {
                        $headers = [];
                    } elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $maxBytes): int {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ];
            if ($public && !filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
                $pinned = array_map(static fn (string $ip): string => str_contains($ip, ':') ? "[$ip]" : $ip, $addresses);
                $options[CURLOPT_RESOLVE] = ["$host:$port:".implode(',', $pinned)];
            }
            curl_setopt_array($curl, $options);
            if (curl_exec($curl) === false) {
                throw new RuntimeException('Unable to retrieve remote resource (cURL error '.curl_errno($curl).')');
            }
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($public && in_array($status, [301, 302, 303, 307, 308], true) && isset($headers['location'])) {
                $url = self::url($headers['location'], $url);
                continue;
            }
            return new HttpResponse($status, $headers, $body, $url->toAsciiString());
        }
        throw new RuntimeException('Too many redirects');
    }
}
