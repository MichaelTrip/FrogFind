<?php

declare(strict_types=1);

namespace FrogFind;

use Throwable;

final class App
{
    public static function requireRetroBrowser(): void
    {
        header('Vary: User-Agent', false);
        header('Cache-Control: private');
        try {
            $enabled = Config::integer('FROGFIND_RETRO_ONLY', 1, 0) !== 0;
            if (!$enabled || RetroBrowser::allows($_SERVER['HTTP_USER_AGENT'] ?? '', RetroBrowser::extraAgents())) {
                return;
            }
        } catch (Throwable $error) {
            error_log('FrogFind browser access configuration: '.$error->getMessage());
            Html::error('Browser access configuration is temporarily unavailable.', 503);
        }

        http_response_code(403);
        header('Cache-Control: private, no-store');
        Html::start('FrogFind!');
        echo '<br><br><center><h1><font size="7"><font color="#008000">Frog</font>Find!</font></h1>';
        echo '<br><h3>FrogFind is for vintage computers and browsers.</h3>';
        echo '<p>Come back with a classic browser to explore the web.</p>';
        echo '<p><small>Try Netscape, classic Internet Explorer, Opera, iCab or Lynx.</small></p>';
        echo '<br><p><a href="/about.php">About FrogFind</a> | <a href="https://github.com/MichaelTrip/FrogFind/issues">Report an issue</a></p>';
        echo '<small>Originally built by <a href="https://youtube.com/ActionRetro">Action Retro</a> | <a href="https://github.com/MichaelTrip/FrogFind">MichaelTrip fork</a> | v'.Config::VERSION.'</small></center>';
        Html::end();
        exit;
    }

    public static function parameter(string $name, int $maxLength): string
    {
        $value = $_GET[$name] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen($value) > $maxLength) {
            Html::error('Invalid or missing request parameter.', 400);
        }
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    public static function limit(string $route, int $default): Store
    {
        try {
            $store = new Store();
            if (!$store->allow(Store::clientIp($_SERVER), $route, Config::integer('FROGFIND_LIMIT_'.strtoupper($route), $default, 0))) {
                header('Retry-After: '.(60 - time() % 60));
                Html::error('Too many requests. Please try again in a minute.', 429);
            }
            return $store;
        } catch (Throwable $error) {
            error_log('FrogFind state unavailable: '.$error->getMessage());
            Html::error('Service temporarily unavailable.', 503);
        }
    }

    public static function url(string $value): string
    {
        try {
            return HttpClient::url($value)->toAsciiString();
        } catch (Throwable) {
            Html::error('Invalid web address.', 400);
        }
    }
}
