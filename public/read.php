<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use FrogFind\ArticleReader;
use FrogFind\App;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\Options;

App::requireRetroBrowser();

$options = Options::current();
$inlineImages = match ($_GET['images'] ?? null) {
    '1' => true,
    '0' => false,
    default => $options->inlineImages,
};

$url = App::url(App::parameter('a', 8192));
App::limit('read', 60);
try {
    $response = (new HttpClient())->get($url);
    if ($response->status < 200 || $response->status >= 300) {
        throw new RuntimeException('Upstream error');
    }
    $mime = $response->mimeType();
    $title = $response->url;
    $images = [];
    if ($mime === 'text/plain') {
        $content = '<pre>'.Html::escape($response->body).'</pre>';
    } elseif (in_array($mime, ['text/html', 'application/xhtml+xml', ''], true)) {
        [$title, $content, $images] = ArticleReader::read($response->body, $response->url, $inlineImages);
    } else {
        $filename = basename((string) parse_url($response->url, PHP_URL_PATH)) ?: 'download';
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'download';
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: '.strlen($response->body));
        echo $response->body;
        exit;
    }
} catch (Throwable) {
    Html::error('Failed to retrieve the article or the file is too large.', 502);
}
$pages = $options->pages($content);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, count($pages));
$readerLink = Html::link('/read.php', 'a', $url);
if ($inlineImages !== $options->inlineImages) {
    $readerLink .= '&images='.($inlineImages ? '1' : '0');
}
$imageToggle = Html::link('/read.php', 'a', $url).'&images='.($inlineImages ? '0' : '1').'&page='.$page;

Html::start(Html::clean($title), true);
echo '<form action="/read.php" method="get"><a href="/">Back to <b><font color="#008000">Frog</font>Find!</b></a> | Browsing URL: <input type="text" size="38" name="a" value="'.Html::escape($url).'"><input type="submit" value="Go!"></form><hr><h1>'.Html::escape(Html::clean($title)).'</h1>';
$links = [];
foreach ($images as $image) {
    try {
        $image = HttpClient::url($image)->toAsciiString();
        $links[] = '<a href="'.Html::escape(Html::link('/image.php', 'i', $image)).'">['.(count($links) + 1).']</a>';
    } catch (Throwable) {
        continue;
    }
}
if ($links !== []) {
    echo '<p><small><a href="'.Html::escape($imageToggle).'">'.($inlineImages ? 'Hide images' : 'Show images').'</a></small></p>';
}
if (!$inlineImages && $links !== []) {
    echo '<p><small>View page images: '.implode(' ', $links).'</small></p>';
}
echo '<basefont size="'.$options->fontSize.'"><div class="reader-size-'.$options->fontSize.'">'.$pages[$page - 1].'</div><br clear="all"><basefont size="3">';
if (count($pages) > 1) {
    echo '<p>Page '.$page.' of '.count($pages).' ';
    if ($page > 1) {
        echo '<a href="'.Html::escape($readerLink.'&page='.($page - 1)).'">Previous</a> ';
    }
    if ($page < count($pages)) {
        echo '<a href="'.Html::escape($readerLink.'&page='.($page + 1)).'">Next</a>';
    }
    echo '</p>';
}
Html::footer();
Html::end();
