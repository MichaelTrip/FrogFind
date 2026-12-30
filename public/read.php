<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use fivefilters\Readability\Readability;
use FrogFind\App;
use FrogFind\Html;
use FrogFind\HttpClient;
use FrogFind\Options;

App::requireRetroBrowser();

$options = Options::current();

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
        $article = (new Readability(fixRelativeURLs: true, originalURL: $response->url, maxElemsToParse: 50000))->parse($response->body);
        $title = $article->title ?: $title;
        $content = $article->hasContent() ? Html::sanitize($article->content ?? '', $response->url, $options->inlineImages) : '<p>No readable article was found.</p>';
        $images = $article->images;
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
Html::start(Html::clean($title));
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
if (!$options->inlineImages && $links !== []) {
    echo '<p><small>View page images: '.implode(' ', $links).'</small></p>';
}
$pages = $options->pages($content);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, count($pages));
echo '<font size="'.$options->fontSize.'">'.$pages[$page - 1].'</font>';
if (count($pages) > 1) {
    echo '<p>Page '.$page.' of '.count($pages).' ';
    if ($page > 1) {
        echo '<a href="'.Html::escape(Html::link('/read.php', 'a', $url).'&page='.($page - 1)).'">Previous</a> ';
    }
    if ($page < count($pages)) {
        echo '<a href="'.Html::escape(Html::link('/read.php', 'a', $url).'&page='.($page + 1)).'">Next</a>';
    }
    echo '</p>';
}
Html::footer();
Html::end();
