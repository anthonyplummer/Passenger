<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Passenger\App;

$root = dirname(__DIR__);
$docs = $root . '/docs';
$session = [];
$server = ['REMOTE_ADDR' => '127.0.0.1'];
$db = tempnam(sys_get_temp_dir(), 'passenger-pages');

if ($db === false) {
    fwrite(STDERR, "FAIL: unable to create temporary database\n");
    exit(1);
}
@unlink($db);

$app = new App(App::connect($db));

function write_static_page(string $path, string $html, string $base): void
{
    $html = str_replace('href="/', 'href="' . $base, $html);
    $html = str_replace('href="' . $base . 'hello/Guest"', 'href="' . $base . 'hello/Guest/"', $html);
    $html = preg_replace(
        '~href="' . preg_quote($base, '~') . '(?:register|login|profile|passengers|logout)"~',
        'href="https://github.com/anthonyplummer/Passenger"',
        $html
    ) ?? $html;
    $html = str_replace(
        'Accounts are on. The first registration becomes the admin. Everyone else boards as a passenger.',
        'This is a static GitHub Pages preview. Registration, login, profiles, and passenger storage require the PHP app.',
        $html
    );
    $html = preg_replace(
        '~<li><a href="[^"]*/(?:login|register)">(?:Log in|Register)</a></li><li><a href="[^"]*/(?:login|register)">(?:Log in|Register)</a></li>~',
        '<li><a href="https://github.com/anthonyplummer/Passenger">Source</a></li>',
        $html
    ) ?? $html;

    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        fwrite(STDERR, "FAIL: unable to create {$directory}\n");
        exit(1);
    }
    if (file_put_contents($path, $html) === false) {
        fwrite(STDERR, "FAIL: unable to write {$path}\n");
        exit(1);
    }
}

if (!is_dir($docs) && !mkdir($docs, 0777, true) && !is_dir($docs)) {
    fwrite(STDERR, "FAIL: unable to create {$docs}\n");
    exit(1);
}

$publicFiles = ['favicon.ico', 'css/passenger.css', 'images/mustache.svg'];
foreach ($publicFiles as $file) {
    $source = $root . '/public/' . $file;
    $destination = $docs . '/' . $file;
    $directory = dirname($destination);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        fwrite(STDERR, "FAIL: unable to create {$directory}\n");
        exit(1);
    }
    if (!copy($source, $destination)) {
        fwrite(STDERR, "FAIL: unable to copy {$source}\n");
        exit(1);
    }
}

$home = $app->handle('GET', '/', [], $server, $session);
write_static_page($docs . '/index.html', $home->body, './');

$stage = $app->handle('GET', '/hello/Guest', [], $server, $session);
write_static_page($docs . '/hello/Guest/index.html', $stage->body, '../../');

@unlink($db);
fwrite(STDOUT, "Static pages exported\n");
