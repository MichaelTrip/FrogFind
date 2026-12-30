<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\News;
use FrogFind\ResourceCache;

App::requireRetroBrowser();

$store = App::limit('news', 30);
$cache = new ResourceCache($store, new HttpClient());
try {
    $feeds = News::feeds();
    $content = $feeds === [] ? '<p>No news feeds have been configured.</p>' : '';
    foreach ($feeds as $feed) {
        try {
            $content .= $cache->get('news', $feed, 900, static fn (string $body, string $finalUrl): string => News::parse($body, $finalUrl));
        } catch (Throwable) {
            $content .= '<p>Unable to load '.Html::escape($feed).'.</p>';
        }
    }
} catch (Throwable) {
    $content = '<p>News configuration is unavailable.</p>';
}
Html::start('FrogFind News');
Html::navigation();
echo '<h1>News</h1>'.$content;
Html::footer();
Html::end();
