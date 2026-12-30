<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

use FrogFind\App;
use FrogFind\Html;
use FrogFind\Options;

App::requireRetroBrowser();

$options = Options::current();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $options = Options::from($_POST);
    $options->save();
    header('Location: /options/', true, 303);
    exit;
}
Html::start('FrogFind Options');
Html::navigation();
echo '<h1>Reading preferences</h1><form action="/options/" method="post"><p>Images: <select name="images"><option value="0"'.($options->inlineImages ? '' : ' selected').'>Links only</option><option value="1"'.($options->inlineImages ? ' selected' : '').'>Show inline</option></select></p><p>Page length: <select name="page">';
foreach ([0 => 'Full article', 20000 => 'About 20 KB', 8000 => 'About 8 KB'] as $value => $label) {
    echo '<option value="'.$value.'"'.($options->pageBytes === $value ? ' selected' : '').'>'.$label.'</option>';
}
echo '</select></p><p>Text size: <select name="font">';
foreach ([4 => 'Normal', 5 => 'Large', 6 => 'Extra large'] as $value => $label) {
    echo '<option value="'.$value.'"'.($options->fontSize === $value ? ' selected' : '').'>'.$label.'</option>';
}
echo '</select></p><input type="submit" value="Save preferences"></form>';
Html::footer();
Html::end();
