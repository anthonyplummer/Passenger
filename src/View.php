<?php

declare(strict_types=1);

namespace Passenger;

final class View
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed>|null $user */
    public static function home(?array $user, string $ip, ?string $flash, int $count, string $csrf): string
    {
        $who = $user ? self::e((string) $user['display_name']) : 'passenger';
        $stage = $user ? '/hello/' . rawurlencode((string) $user['username']) : '/hello/Guest';
        $body = '';
        if ($flash) {
            $body .= '<div class="alert alert-info">' . self::e($flash) . '</div>';
        }
        $primary = '<a class="btn btn-primary btn-lg" href="' . self::e($stage) . '" role="button">Enter the stage</a>';
        $secondary = $user
            ? '<a class="btn btn-default btn-lg" href="/profile">Profile</a>'
            : '<a class="btn btn-default btn-lg" href="/register">Register</a>';
        $safeIp = self::e($ip);
        $body .= '<div class="row"><div class="container"><h2>PHP Launch Pad</h2></div></div>'
            . '<div class="row"><div class="container"><div class="jumbotron">'
            . '<h3>Welcome to my PHP sandbox, ' . $who . '.</h3>'
            . '<h5>logging in from <span class="ip">' . $safeIp . '</span></h5>'
            . '<p>Accounts are on. The first registration becomes the admin. Everyone else boards as a passenger.</p>'
            . '<p>' . $primary . ' ' . $secondary . '</p></div></div></div>'
            . '<div class="row"><div class="container"><div class="col-md-4 col-md-offset-2"><h2>' . (int) $count
            . '</h2><p>passengers aboard</p></div><div class="col-md-4"><h4>Template for a PHP record engine. '
            . 'Request IP is the address this server actually accepted, not a client-supplied header.</h4></div></div></div>';
        return self::layout('Launch pad', $body, $user, $ip, $csrf);
    }

    /** @param array<string, mixed>|null $user */
    public static function stage(?array $user, string $name, string $ip, string $csrf): string
    {
        $visitor = self::e($user ? (string) $user['display_name'] : 'Guest');
        $class = self::e($user ? (string) $user['class_name'] : 'Unassigned');
        $race = self::e($user ? (string) $user['race'] : '—');
        $level = self::e($user ? (string) $user['level'] : '—');
        $safeName = self::e($name);
        $safeIp = self::e($ip);
        $body = '<div class="row"><div class="container"><div class="col-md-8">'
            . '<h1>Hello ' . $visitor . '</h1>'
            . '<p>Welcome to the dojo. First things first. Let\'s get you out of those unsanitized datasets and set you up in something proper.</p>'
            . '<p>The node column is the name on this route (<code>' . $safeName . '</code>). The rest of the row is the signed-in passenger, when there is one.</p>'
            . '</div><div class="col-md-4"><h2>Key Exposure Elements</h2>'
            . '<table class="table table-bordered elementsTable"><tr><th colspan="4">(KEE)</th></tr>'
            . '<tr><td>Title</td><td>Level</td><td>Node</td><td>Race</td></tr>'
            . '<tr><td>' . $class . '</td><td>' . $level . '</td><td>' . $safeName . '</td><td>' . $race . '</td></tr>'
            . '</table></div><div id="greeting" class="col-md-12"><h3>What can I help you with today?</h3>'
            . '<p>Request IP ' . $safeIp . '</p></div></div></div>';
        return self::layout('Stage', $body, $user, $ip, $csrf);
    }

    /**
     * @param array<string, mixed>|null $user
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    public static function register(?array $user, string $ip, string $csrf, array $errors, array $old): string
    {
        $body = '<h2>Register</h2>' . self::errors($errors) . '<form method="post" action="/register" class="form-horizontal">'
            . self::csrf($csrf)
            . self::field('username', 'Username', $old['username'] ?? '', '3–32 letters, numbers, underscore')
            . self::field('email', 'Email', $old['email'] ?? '', '', 'email')
            . self::field('password', 'Password', '', '8–72 characters', 'password')
            . self::field('display_name', 'Display name', $old['display_name'] ?? '', '')
            . '<button class="btn btn-primary" type="submit">Create passenger</button></form>';
        return self::layout('Register', $body, $user, $ip, $csrf);
    }

    /**
     * @param array<string, mixed>|null $user
     * @param array<string, string> $errors
     */
    public static function login(?array $user, string $ip, string $csrf, array $errors, string $username): string
    {
        $body = '<h2>Log in</h2>' . self::errors($errors) . '<form method="post" action="/login">'
            . self::csrf($csrf)
            . self::field('username', 'Username', $username)
            . self::field('password', 'Password', '', '', 'password')
            . '<button class="btn btn-primary" type="submit">Log in</button></form>';
        return self::layout('Log in', $body, $user, $ip, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $errors
     */
    public static function profile(array $user, string $ip, string $csrf, array $errors, ?string $flash): string
    {
        $note = $flash ? '<div class="alert alert-success">' . self::e($flash) . '</div>' : '';
        $body = '<h2>Profile</h2>' . $note . self::errors($errors)
            . '<p>Signed in as <strong>' . self::e((string) $user['username']) . '</strong> · ' . self::e((string) $user['email']) . '</p>'
            . '<form method="post" action="/profile">'
            . self::csrf($csrf)
            . self::field('display_name', 'Display name', (string) $user['display_name'])
            . self::field('level', 'Level', (string) $user['level'], '1–100', 'number')
            . self::field('class_name', 'Class', (string) $user['class_name'])
            . self::field('race', 'Race', (string) $user['race'])
            . '<button class="btn btn-primary" type="submit">Save</button></form>';
        return self::layout('Profile', $body, $user, $ip, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $rows
     */
    public static function passengers(array $user, string $ip, array $rows, bool $admin, string $csrf): string
    {
        $trs = '';
        foreach ($rows as $row) {
            $email = $admin ? '<td>' . self::e((string) $row['email']) . '</td>' : '';
            $trs .= '<tr><td>' . self::e((string) $row['display_name']) . '</td><td>'
                . self::e((string) $row['level']) . '</td><td>' . self::e((string) $row['class_name'])
                . '</td><td>' . self::e((string) $row['race']) . '</td><td>'
                . self::e((string) $row['created_at']) . '</td>' . $email . '</tr>';
        }
        $emailHead = $admin ? '<th>Email</th>' : '';
        $body = '<h2>Passengers</h2><table class="table table-striped"><tr><th>Name</th><th>Level</th><th>Class</th><th>Race</th><th>Boarded</th>'
            . $emailHead . '</tr>' . $trs . '</table>';
        return self::layout('Passengers', $body, $user, $ip, $csrf);
    }

    /** @param array<string, mixed>|null $user */
    public static function missing(?array $user, string $ip, string $csrf): string
    {
        return self::layout('Not found', '<h2>No such route</h2><p><a href="/">Back to the launch pad</a></p>', $user, $ip, $csrf);
    }

    /** @param array<string, string> $errors */
    private static function errors(array $errors): string
    {
        if ($errors === []) {
            return '';
        }
        $items = '';
        foreach ($errors as $error) {
            $items .= '<li>' . self::e($error) . '</li>';
        }
        return '<div class="alert alert-danger"><ul>' . $items . '</ul></div>';
    }

    private static function csrf(string $csrf): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">';
    }

    private static function field(string $name, string $label, string $value, string $help = '', string $type = 'text'): string
    {
        $helpHtml = $help === '' ? '' : '<p class="help-block">' . self::e($help) . '</p>';
        return '<div class="form-group"><label for="' . self::e($name) . '">' . self::e($label) . '</label>'
            . '<input class="form-control" id="' . self::e($name) . '" name="' . self::e($name) . '" type="' . self::e($type)
            . '" value="' . self::e($value) . '">' . $helpHtml . '</div>';
    }

    /** @param array<string, mixed>|null $user */
    private static function layout(string $title, string $body, ?array $user, string $ip, string $csrf): string
    {
        $safeTitle = self::e($title);
        $safeIp = self::e($ip);
        $stage = '/hello/' . rawurlencode($user ? (string) $user['username'] : 'Guest');
        if ($user) {
            $account = '<li><a href="/profile">Profile</a></li><li><a href="/passengers">Passengers</a></li>'
                . '<li><form class="navbar-form" method="post" action="/logout">' . self::csrf($csrf)
                . '<button class="btn btn-link" type="submit">Log out</button></form></li>';
        } else {
            $account = '<li><a href="/login">Log in</a></li><li><a href="/register">Register</a></li>';
        }
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$safeTitle} · Passenger</title>
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@3.4.1/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="/css/passenger.css">
</head>
<body>
<nav class="navbar navbar-default">
  <div class="container-fluid">
    <div class="navbar-header">
      <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#nav" aria-expanded="false">
        <span class="sr-only">Toggle navigation</span>
        <span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
      </button>
      <a class="navbar-brand" href="/">Passenger</a>
    </div>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="nav navbar-nav">
        <li><a href="/">Launch</a></li>
        <li><a href="{$stage}">Stage</a></li>
        <li class="dropdown">
          <a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">More Apps <span class="caret"></span></a>
          <ul class="dropdown-menu">
            <li><a href="https://github.com/plummera/Projekt_Phusion">Projekt Phusion</a></li>
            <li><a href="https://github.com/plummera/Vlo">Vlough</a></li>
            <li><a href="https://github.com/plummera/OverWatch">OverWatch</a></li>
          </ul>
        </li>
      </ul>
      <ul class="nav navbar-nav navbar-right">{$account}</ul>
    </div>
  </div>
</nav>
<main class="container">{$body}</main>
<footer class="container text-muted">Passenger · request IP {$safeIp}</footer>
<script src="https://code.jquery.com/jquery-2.2.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@3.4.1/dist/js/bootstrap.min.js"></script>
</body>
</html>
HTML;
    }
}
