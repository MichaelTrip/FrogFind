<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\Image;

App::requireRetroBrowser();

$url = App::url(App::parameter('i', 8192));
App::limit('image', 120);
try {
    $response = (new HttpClient())->get($url);
    if ($response->status < 200 || $response->status >= 300) {
        throw new RuntimeException('Upstream error');
    }
    [$type, $image] = Image::resize($response->body, ($_GET['size'] ?? '') === 'inline');
} catch (Throwable) {
    Html::error('Image failed or is unsupported.', 502);
}
header('Content-Type: image/'.$type);
header('X-Content-Type-Options: nosniff');
if ($type === 'png') {
    imagepng($image, null, 8);
} else {
    imagejpeg($image, null, 80);
}
