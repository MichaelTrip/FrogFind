<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Html;

App::requireRetroBrowser();

$url = App::url(App::parameter('i', 8192));
$back = '/';
$referrer = $_SERVER['HTTP_REFERER'] ?? '';
if (parse_url($referrer, PHP_URL_PATH) === '/read.php' && is_string(parse_url($referrer, PHP_URL_QUERY))) {
    $back = '/read.php?'.parse_url($referrer, PHP_URL_QUERY);
}
Html::start('FrogFind Image Viewer');
echo '<small><a href="'.Html::escape($back).'">Back to previous page</a></small><p><small><b>Viewing image:</b> '.Html::escape($url).'</small></p><img src="'.Html::escape(Html::link('/image_compressed.php', 'i', $url)).'" alt="Image"><br><br>';
Html::end();
