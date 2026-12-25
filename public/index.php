<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();

$dbPath = getenv('PASSENGER_DB');
if (!is_string($dbPath) || $dbPath === '') {
    $dbPath = dirname(__DIR__) . '/data/passenger.sqlite';
}

$app = new Passenger\App(Passenger\App::connect($dbPath));
$response = $app->handle(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/',
    $_POST,
    $_SERVER,
    $_SESSION
);

if (!empty($_SESSION['_regenerate'])) {
    unset($_SESSION['_regenerate']);
    session_regenerate_id(true);
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) {
    header($name . ': ' . $value);
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
echo $response->body;
