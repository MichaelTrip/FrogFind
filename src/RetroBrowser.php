<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;

final class RetroBrowser
{
    /** @param list<string> $extraAgents */
    public static function allows(string $agent, array $extraAgents = []): bool
    {
        if (trim($agent) === '' || strlen($agent) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $agent)) {
            return false;
        }
        if (in_array($agent, $extraAgents, true)) {
            return true;
        }

        // Exclude automated clients and Chromium-based browsers identifying as legacy Opera or IE.
        if (preg_match('~(?:bot\b|crawler\b|spider\b|headless|curl/|wget/|python-requests|go-http-client|libwww-perl|scrapy|Edg(?:e|A|iOS)?/|OPR/|CriOS/|FxiOS/|SamsungBrowser/)~i', $agent)) {
            return false;
        }

        // A browser version is evaluated before its Mozilla compatibility prefix.
        // These limits are FrogFind's compatibility policy.
        $browserLimits = [
            'Chrome' => 49,
            'Chromium' => 49,
            'Firefox' => 52,
            'MSIE' => 8,
            'Netscape' => 9,
            'Netscape6' => 6,
            'iCab' => 5,
        ];
        foreach ($browserLimits as $browser => $maximum) {
            if (preg_match('~\b'.$browser.'[/ ](\d+)~i', $agent, $version)) {
                return (int) $version[1] >= 1 && (int) $version[1] <= $maximum && !self::modernPlatform($agent);
            }
        }

        if (preg_match('~\bOpera[/ ](\d+)~i', $agent, $version)) {
            if (preg_match('~\bVersion/(\d+)~i', $agent, $actualVersion)) {
                $version = $actualVersion;
            }
            return (int) $version[1] >= 1 && (int) $version[1] <= 12 && !self::modernPlatform($agent);
        }

        if (preg_match('~\bSafari/(\d+)~i', $agent, $build)) {
            if (preg_match('~\bVersion/(\d+)~i', $agent, $version)) {
                return (int) $version[1] >= 1 && (int) $version[1] <= 5 && !self::modernPlatform($agent);
            }
            return (int) $build[1] <= 534 && !self::modernPlatform($agent);
        }

        // Text browsers and browsers primarily used with classic computing platforms.
        if (preg_match('~(?:^|[\s(;])(?:Lynx|Links|ELinks|w3m|Dillo|NetSurf|IBrowse|Voyager|AWeb|AWeb-II|Bobcat|Mosaic|NCSA_Mosaic|Classilla|RetroZilla|TenFourFox|HotJava)(?:[/ ;)]|$)~i', $agent)) {
            return true;
        }

        // Unknown Mozilla/5.0 clients and generic compatibility agents are denied.
        return preg_match('~^Mozilla/[1-4](?:\.\d+)*(?:N)?(?:\s|$)~i', $agent) === 1
            && !preg_match('~\b(?:compatible|Trident|AppleWebKit|Gecko)\b~i', $agent)
            && !self::modernPlatform($agent);
    }

    private static function modernPlatform(string $agent): bool
    {
        if (preg_match('~Windows NT (\d+)(?:\.(\d+))?~i', $agent, $version)) {
            $major = (int) $version[1];
            $minor = (int) ($version[2] ?? 0);
            if ($major > 6 || ($major === 6 && $minor >= 2)) {
                return true;
            }
        }
        return preg_match('~\b(?:Android|iPhone|iPad|iPod|CrOS)\b|Mac OS X (?:1[1-9]|[2-9]\d)(?:[_.]|\b)|Mac OS X 10[_.](?:1[0-9]|[2-9]\d)(?:[_.]|\b)~i', $agent) === 1;
    }

    /** @return list<string> */
    public static function extraAgents(): array
    {
        $agents = json_decode(Config::string('FROGFIND_RETRO_ALLOW_AGENTS', '[]'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($agents) || !array_is_list($agents)) {
            throw new RuntimeException('FROGFIND_RETRO_ALLOW_AGENTS must be a JSON array');
        }
        foreach ($agents as $agent) {
            if (!is_string($agent) || trim($agent) === '' || strlen($agent) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $agent)) {
                throw new RuntimeException('Invalid retro User-Agent');
            }
        }
        return $agents;
    }
}
