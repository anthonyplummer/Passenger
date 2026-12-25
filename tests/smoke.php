<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Passenger\App;

$db = tempnam(sys_get_temp_dir(), 'passenger');
if ($db === false) {
    fwrite(STDERR, "FAIL: temp db\n");
    exit(1);
}
@unlink($db);

$app = new App(App::connect($db));
$session = [];
$server = ['REMOTE_ADDR' => '203.0.113.10'];

function check(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function csrf(string $html): string
{
    if (preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $match) !== 1) {
        fwrite(STDERR, "FAIL: csrf missing\n");
        exit(1);
    }
    return $match[1];
}

$home = $app->handle('GET', '/', [], $server, $session);
check($home->status === 200, 'home status');
check(str_contains($home->body, 'logging in from'), 'home copy');
check(str_contains($home->body, '203.0.113.10'), 'home ip');
check(!str_contains($home->body, 'Log out'), 'guest has no logout');

$spoof = $app->handle('GET', '/', [], ['REMOTE_ADDR' => '203.0.113.10', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'], $session);
check(str_contains($spoof->body, '203.0.113.10'), 'ignores forwarded header');
check(!str_contains($spoof->body, '1.2.3.4'), 'forwarded header not displayed');

$escaped = '&' . 'lt;script&' . 'gt;';
$stage = $app->handle('GET', '/hello/%3Cscript%3E', [], $server, $session);
check($stage->status === 200, 'stage status');
check(str_contains($stage->body, '<code>' . $escaped . '</code>'), 'stage escapes');
check(str_contains($stage->body, 'Hello Guest'), 'guest greeting');

$bad = $app->handle('POST', '/register', ['username' => 'ada'], $server, $session);
check($bad->status === 403, 'register csrf');

$token = csrf($app->handle('GET', '/register', [], $server, $session)->body);
$reg = $app->handle('POST', '/register', [
    '_csrf' => $token,
    'username' => 'ada',
    'email' => 'ada@example.com',
    'password' => 'correct horse',
    'display_name' => 'Ada Lovelace',
], $server, $session);
check($reg->status === 302 && ($reg->headers['Location'] ?? '') === '/profile', 'register redirects');
check(($session['user_id'] ?? 0) === 1, 'session user');
check(!empty($session['_regenerate']), 'regenerate flag');

$profile = $app->handle('GET', '/profile', [], $server, $session);
check($profile->status === 200, 'profile status');
check(str_contains($profile->body, 'Ada Lovelace'), 'profile name');
check(str_contains($profile->body, 'You are the admin'), 'first user admin flash');
check(str_contains($profile->body, 'Log out'), 'logout shown');

$token = csrf($profile->body);
$saved = $app->handle('POST', '/profile', [
    '_csrf' => $token,
    'display_name' => 'Countess Ada',
    'level' => '12',
    'class_name' => 'Analyst',
    'race' => 'Human',
], $server, $session);
check($saved->status === 302, 'profile save');
$profile = $app->handle('GET', '/profile', [], $server, $session);
check(str_contains($profile->body, 'Countess Ada'), 'saved name');
check(str_contains($profile->body, 'Analyst'), 'saved class');

$roster = $app->handle('GET', '/passengers', [], $server, $session);
check(str_contains($roster->body, 'ada@example.com'), 'admin sees email');

$app->handle('POST', '/logout', ['_csrf' => csrf($roster->body)], $server, $session);
check(!isset($session['user_id']), 'logged out');

$again = $app->handle('POST', '/register', [
    '_csrf' => csrf($app->handle('GET', '/register', [], $server, $session)->body),
    'username' => 'ada',
    'email' => 'other@example.com',
    'password' => 'correct horse',
    'display_name' => 'Duplicate',
], $server, $session);
check($again->status === 422, 'duplicate rejected');

$second = $app->handle('POST', '/register', [
    '_csrf' => csrf($app->handle('GET', '/register', [], $server, $session)->body),
    'username' => 'grace',
    'email' => 'grace@example.com',
    'password' => 'another secret',
    'display_name' => 'Grace',
], $server, $session);
check($second->status === 302, 'second user');
$roster = $app->handle('GET', '/passengers', [], $server, $session);
check(!str_contains($roster->body, 'ada@example.com'), 'non-admin hides email');
check(str_contains($roster->body, 'Countess Ada'), 'roster shows names');

$app->handle('POST', '/logout', ['_csrf' => csrf($roster->body)], $server, $session);
$miss = $app->handle('POST', '/login', [
    '_csrf' => csrf($app->handle('GET', '/login', [], $server, $session)->body),
    'username' => 'grace',
    'password' => 'nope',
], $server, $session);
check($miss->status === 422 && str_contains($miss->body, 'Unknown username or password'), 'bad password');

$hit = $app->handle('POST', '/login', [
    '_csrf' => csrf($miss->body),
    'username' => 'grace',
    'password' => 'another secret',
], $server, $session);
check($hit->status === 302 && ($hit->headers['Location'] ?? '') === '/', 'login ok');

$unknown = $app->handle('GET', '/nope', [], ['REMOTE_ADDR' => 'not-an-ip'], $session);
check($unknown->status === 404, 'missing route');
check(str_contains($unknown->body, 'UNKNOWN'), 'bad ip');

@unlink($db);
fwrite(STDOUT, "ok\n");
