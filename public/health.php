<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

header('Content-Type: text/plain');
try {
    (new FrogFind\Store())->db->query('SELECT 1');
    echo 'OK';
} catch (Throwable) {
    http_response_code(503);
    echo 'Unavailable';
}
