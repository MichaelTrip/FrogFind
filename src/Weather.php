<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;

final class Weather
{
    public function __construct(private readonly ResourceCache $cache)
    {
    }

    public function forecast(string $location): string
    {
        [$name, $qualifier] = array_pad(array_map('trim', explode(',', $location, 2)), 2, '');
        $url = 'https://geocoding-api.open-meteo.com/v1/search?'.http_build_query(['name' => $name, 'count' => $qualifier === '' ? 1 : 50, 'language' => 'en', 'format' => 'json']);
        $geo = json_decode($this->cache->get('geocode', $url, 86400, self::json(...)), true, flags: JSON_THROW_ON_ERROR);
        $place = self::matchLocation($geo['results'] ?? [], $qualifier);
        if (!is_array($place) || !is_numeric($place['latitude'] ?? null) || !is_numeric($place['longitude'] ?? null)) {
            throw new RuntimeException('Location not found');
        }
        $params = [
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'current' => 'temperature_2m,weather_code,wind_speed_10m',
            'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
            'timezone' => 'auto',
            'forecast_days' => 5,
        ];
        $url = 'https://api.open-meteo.com/v1/forecast?'.http_build_query($params);
        $weather = json_decode($this->cache->get('weather', $url, 900, self::json(...)), true, flags: JSON_THROW_ON_ERROR);
        return self::render($weather, implode(', ', array_filter([$place['name'] ?? '', $place['admin1'] ?? '', $place['country'] ?? ''])));
    }

    /** @param list<array<string, mixed>> $places
     * @return array<string, mixed>|null
     */
    public static function matchLocation(array $places, string $qualifier): ?array
    {
        $qualifier = preg_replace('/^the /i', '', mb_strtolower($qualifier));
        foreach ($places as $place) {
            if ($qualifier === '') {
                return $place;
            }
            foreach (['country', 'country_code', 'admin1', 'admin2', 'admin3', 'admin4'] as $field) {
                if (isset($place[$field]) && preg_replace('/^the /i', '', mb_strtolower((string) $place[$field])) === $qualifier) {
                    return $place;
                }
            }
        }
        return null;
    }

    public static function json(string $body): string
    {
        $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !empty($data['error'])) {
            throw new RuntimeException('Invalid weather response');
        }
        return $body;
    }

    /** @param array<string, mixed> $data */
    public static function render(array $data, string $location): string
    {
        $current = $data['current'] ?? [];
        $daily = $data['daily'] ?? [];
        if (!isset($current['temperature_2m'], $current['weather_code'], $daily['time']) || !is_array($daily['time'])) {
            throw new RuntimeException('Weather data unavailable');
        }
        $output = '<h2>'.Html::escape($location).'</h2><p><b>Now:</b> '.Html::escape((string) $current['temperature_2m']).' &deg;C, '.self::description((int) $current['weather_code']).'<br>Wind: '.Html::escape((string) ($current['wind_speed_10m'] ?? '-')).' km/h<br>Updated: '.Html::escape((string) ($current['time'] ?? '')).'</p><h3>5-day forecast</h3><ul>';
        foreach ($daily['time'] as $index => $date) {
            $output .= '<li>'.Html::escape((string) $date).': '.self::description((int) ($daily['weather_code'][$index] ?? -1)).', '.Html::escape((string) ($daily['temperature_2m_min'][$index] ?? '-')).' to '.Html::escape((string) ($daily['temperature_2m_max'][$index] ?? '-')).' &deg;C, rain '.Html::escape((string) ($daily['precipitation_probability_max'][$index] ?? '-')).'%</li>';
        }
        return $output.'</ul>';
    }

    private static function description(int $code): string
    {
        return match (true) {
            $code === 0 => 'Clear',
            $code === 1 || $code === 2 => 'Partly cloudy',
            $code === 3 => 'Overcast',
            $code === 45 || $code === 48 => 'Fog',
            $code >= 51 && $code <= 57 => 'Drizzle',
            $code >= 61 && $code <= 67 => 'Rain',
            $code >= 71 && $code <= 77 => 'Snow',
            $code >= 80 && $code <= 82 => 'Rain showers',
            $code === 85 || $code === 86 => 'Snow showers',
            $code >= 95 && $code <= 99 => 'Thunderstorms',
            default => 'Unknown',
        };
    }
}
