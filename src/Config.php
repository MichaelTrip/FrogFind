<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;

final class Config
{
    public const VERSION = '2.0.0';

    public static function randomUserAgent(): string
    {
        $agents = self::userAgents();
        return $agents[array_rand($agents)];
    }

    public static function integer(string $name, int $default, int $minimum = 1): int
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            return $default;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($parsed === false) {
            throw new RuntimeException("Invalid configuration: $name");
        }
        return $parsed;
    }

    public static function string(string $name, string $default): string
    {
        $value = getenv($name);
        return $value === false || $value === '' ? $default : $value;
    }

    /** @return list<string> */
    public static function userAgents(): array
    {
        $defaults = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
            'Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36 Edg/143.0.0.0',
        ];
        $custom = getenv('FROGFIND_USER_AGENTS');
        if ($custom === false || $custom === '') {
            return $defaults;
        }
        $agents = json_decode($custom, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($agents) || !array_is_list($agents) || $agents === []) {
            throw new RuntimeException('FROGFIND_USER_AGENTS must be a non-empty JSON array');
        }
        foreach ($agents as $agent) {
            if (!is_string($agent) || trim($agent) === '' || preg_match('/[\x00-\x1f\x7f]/', $agent)) {
                throw new RuntimeException('Invalid User-Agent');
            }
        }
        return $agents;
    }
}
