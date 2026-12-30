<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Config;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\ResourceCache;
use FrogFind\Weather;

App::requireRetroBrowser();

$location = isset($_GET['location']) ? trim(App::parameter('location', 120)) : Config::string('FROGFIND_WEATHER_LOCATION', '');
$content = '';
if ($location !== '') {
    $store = App::limit('weather', 30);
    try {
        $content = (new Weather(new ResourceCache($store, new HttpClient())))->forecast($location);
    } catch (Throwable) {
        $content = '<p>Unable to retrieve weather for this location.</p>';
    }
}
Html::start('FrogFind Weather');
Html::navigation();
echo '<h1>Weather</h1><form action="/weather/" method="get">City or postal code: <input name="location" size="30" value="'.Html::escape($location).'"><input type="submit" value="Forecast"></form>'.$content.'<p><small>Weather data by <a href="https://open-meteo.com/">Open-Meteo</a></small></p>';
Html::footer();
Html::end();
