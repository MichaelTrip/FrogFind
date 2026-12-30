<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Config;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\Search;
use FrogFind\Options;

App::requireRetroBrowser();

$query = null;
$results = '';
if (isset($_GET['q'])) {
    $query = trim(App::parameter('q', 512));
    $store = App::limit('search', 30);
    try {
        $results = (new Search($store, new HttpClient()))->results($query);
    } catch (Throwable) {
        http_response_code(503);
        $blockedUntil = (int) $store->db->query('SELECT blocked_until FROM upstream WHERE id = 1')->fetchColumn();
        $fallback = Config::string('FROGFIND_SEARXNG_URL', '') !== '';
        if ($fallback) {
            $fallbackUntil = (int) $store->db->query('SELECT blocked_until FROM searxng_state WHERE id = 1')->fetchColumn();
            $blockedUntil = min($blockedUntil, $fallbackUntil);
        }
        $wait = max(0, $blockedUntil - time());
        header('Retry-After: '.max(1, $wait));
        $results = $fallback
            ? '<p>DuckDuckGo and SearXNG are temporarily unavailable.'
            : '<p>DuckDuckGo is temporarily unavailable.';
        $results .= $wait > 0 ? ' Please try again in '.$wait.' seconds.</p>' : ' Please try again shortly.</p>';
    }
}
Html::start('FrogFind!');
if ($query !== null) {
    Html::navigation($query);
    echo '<br><center>Search Results for <b>'.Html::escape($query).'</b></center><br><hr><font size="'.Options::current()->fontSize.'">'.$results.'</font>';
} else {
    ?>
    <br><br><center><h1><font size="7"><font color="#008000">Frog</font>Find!</font></h1></center>
    <center><h3>The Search Engine for Vintage Computers</h3></center>
    <br><br>
    <form action="/" method="get"><center>
        Leap to: <input type="text" size="30" name="q"><br>
        <input type="submit" value="Ribbbit!">
    </center></form>
    <br><br><br>
    <center><small>Originally built by <b><a href="https://youtube.com/ActionRetro">Action Retro</a></b> | <a href="https://github.com/MichaelTrip/FrogFind">MichaelTrip fork</a> | <a href="about.php">Why build such a thing?</a></small><br>
    <small>Powered by DuckDuckGo<?= Config::string('FROGFIND_SEARXNG_URL', '') !== '' ? ' and SearXNG' : '' ?></small></center>
    <?php
}
Html::footer();
Html::end();
