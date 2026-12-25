<?php

declare(strict_types=1);

namespace Passenger;

final class App
{
    public function __construct(private readonly \PDO $db)
    {
    }

    public static function connect(string $path): \PDO
    {
        $pdo = new \PDO('sqlite:' . $path, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS passenger (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                roles TEXT NOT NULL,
                display_name TEXT NOT NULL,
                level INTEGER NOT NULL DEFAULT 1,
                class_name TEXT NOT NULL DEFAULT 'Unassigned',
                race TEXT NOT NULL DEFAULT 'Human',
                created_at TEXT NOT NULL
            )
        SQL);
        return $pdo;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $session
     */
    public function handle(string $method, string $uri, array $post, array $server, array &$session): Response
    {
        $method = strtoupper($method);
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }
        if (str_contains($path, "\0")) {
            return $this->plain(400, 'Bad request');
        }
        $path = rawurldecode($path);
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        if (!isset($session['csrf']) || !is_string($session['csrf']) || strlen($session['csrf']) < 32) {
            $session['csrf'] = bin2hex(random_bytes(16));
        }
        $csrf = $session['csrf'];
        $ip = $this->clientIp($server);
        $user = $this->currentUser($session);

        if ($method === 'GET' && $path === '/') {
            return $this->html(View::home($user, $ip, $this->takeFlash($session), $this->count(), $csrf));
        }
        if ($method === 'GET' && preg_match('#^/hello/([^/]+)$#', $path, $match) === 1) {
            if (strlen($match[1]) > 64) {
                return $this->plain(400, 'Name is too long');
            }
            return $this->html(View::stage($user, $match[1], $ip, $csrf));
        }
        if ($path === '/register') {
            return $this->register($method, $post, $session, $user, $ip, $csrf);
        }
        if ($path === '/login') {
            return $this->login($method, $post, $session, $user, $ip, $csrf);
        }
        if ($path === '/logout' && $method === 'POST') {
            if (!$this->csrfOk($post, $csrf)) {
                return $this->plain(403, 'Invalid session token');
            }
            unset($session['user_id']);
            $session['flash'] = 'Signed out.';
            $session['_regenerate'] = true;
            $session['csrf'] = bin2hex(random_bytes(16));
            return $this->redirect('/');
        }
        if ($path === '/profile') {
            if ($user === null) {
                return $this->redirect('/login');
            }
            return $this->profile($method, $post, $session, $user, $ip, $csrf);
        }
        if ($method === 'GET' && $path === '/passengers') {
            if ($user === null) {
                return $this->redirect('/login');
            }
            $admin = $this->isAdmin($user);
            return $this->html(View::passengers($user, $ip, $this->roster($admin), $admin, $csrf));
        }

        if (!in_array($method, ['GET', 'POST'], true)) {
            return $this->plain(405, 'Method not allowed');
        }
        return $this->html(View::missing($user, $ip, $csrf), 404);
    }

    /** @param array<string, mixed> $server */
    public function clientIp(array $server): string
    {
        $ip = $server['REMOTE_ADDR'] ?? '';
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 'UNKNOWN';
        }
        return $ip;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     * @param array<string, mixed>|null $user
     */
    private function register(string $method, array $post, array &$session, ?array $user, string $ip, string $csrf): Response
    {
        if ($user !== null) {
            return $this->redirect('/');
        }
        if ($method === 'GET') {
            return $this->html(View::register(null, $ip, $csrf, [], []));
        }
        if ($method !== 'POST') {
            return $this->plain(405, 'Method not allowed');
        }
        if (!$this->csrfOk($post, $csrf)) {
            return $this->plain(403, 'Invalid session token');
        }
        $errors = [];
        $username = $this->str($post, 'username');
        $email = $this->str($post, 'email');
        $password = $this->str($post, 'password');
        $display = $this->str($post, 'display_name');
        if (preg_match('/^[A-Za-z0-9_]{3,32}$/', $username) !== 1) {
            $errors['username'] = 'Username must be 3–32 letters, numbers, or underscores.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $errors['email'] = 'Enter a valid email.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors['password'] = 'Password must be 8–72 characters.';
        }
        if ($display === '' || strlen($display) > 80 || preg_match('/[\x00-\x1F\x7F]/', $display) === 1) {
            $errors['display_name'] = 'Display name must be 1–80 characters.';
        }
        if ($errors === [] && $this->taken($username, $email)) {
            $errors['username'] = 'That username or email is already aboard.';
        }
        if ($errors !== []) {
            return $this->html(View::register(null, $ip, $csrf, $errors, [
                'username' => $username,
                'email' => $email,
                'display_name' => $display,
            ]), 422);
        }
        $roles = $this->count() === 0 ? 'ROLE_ADMIN,ROLE_USER' : 'ROLE_USER';
        $stmt = $this->db->prepare(
            'INSERT INTO passenger (username, email, password_hash, roles, display_name, level, class_name, race, created_at)
             VALUES (:username, :email, :password_hash, :roles, :display_name, 1, :class_name, :race, :created_at)'
        );
        $stmt->execute([
            'username' => $username,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'roles' => $roles,
            'display_name' => $display,
            'class_name' => 'Unassigned',
            'race' => 'Human',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $session['user_id'] = (int) $this->db->lastInsertId();
        $session['_regenerate'] = true;
        $session['csrf'] = bin2hex(random_bytes(16));
        $session['flash'] = $roles === 'ROLE_ADMIN,ROLE_USER'
            ? 'Welcome aboard. You are the admin.'
            : 'Welcome aboard.';
        return $this->redirect('/profile');
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     * @param array<string, mixed>|null $user
     */
    private function login(string $method, array $post, array &$session, ?array $user, string $ip, string $csrf): Response
    {
        if ($user !== null) {
            return $this->redirect('/');
        }
        if ($method === 'GET') {
            return $this->html(View::login(null, $ip, $csrf, [], ''));
        }
        if ($method !== 'POST') {
            return $this->plain(405, 'Method not allowed');
        }
        if (!$this->csrfOk($post, $csrf)) {
            return $this->plain(403, 'Invalid session token');
        }
        $username = $this->str($post, 'username');
        $password = $this->str($post, 'password');
        $stmt = $this->db->prepare('SELECT id, password_hash FROM passenger WHERE username = :username');
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch();
        $hash = is_array($row) ? (string) $row['password_hash'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $ok = password_verify($password, $hash) && is_array($row);
        if (!$ok) {
            return $this->html(View::login(null, $ip, $csrf, ['form' => 'Unknown username or password.'], $username), 422);
        }
        $session['user_id'] = (int) $row['id'];
        $session['_regenerate'] = true;
        $session['csrf'] = bin2hex(random_bytes(16));
        $session['flash'] = 'Logged in.';
        return $this->redirect('/');
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     * @param array<string, mixed> $user
     */
    private function profile(string $method, array $post, array &$session, array $user, string $ip, string $csrf): Response
    {
        if ($method === 'GET') {
            return $this->html(View::profile($user, $ip, $csrf, [], $this->takeFlash($session)));
        }
        if ($method !== 'POST') {
            return $this->plain(405, 'Method not allowed');
        }
        if (!$this->csrfOk($post, $csrf)) {
            return $this->plain(403, 'Invalid session token');
        }
        $display = $this->str($post, 'display_name');
        $class = $this->str($post, 'class_name');
        $race = $this->str($post, 'race');
        $levelRaw = $this->str($post, 'level');
        $errors = [];
        if ($display === '' || strlen($display) > 80 || preg_match('/[\x00-\x1F\x7F]/', $display) === 1) {
            $errors['display_name'] = 'Display name must be 1–80 characters.';
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 \'-]{0,39}$/', $class) !== 1) {
            $errors['class_name'] = 'Class must be 1–40 letters, numbers, spaces, apostrophes, or hyphens.';
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 \'-]{0,39}$/', $race) !== 1) {
            $errors['race'] = 'Race must be 1–40 letters, numbers, spaces, apostrophes, or hyphens.';
        }
        $level = filter_var($levelRaw, FILTER_VALIDATE_INT);
        if ($level === false || $level < 1 || $level > 100) {
            $errors['level'] = 'Level must be a whole number from 1 to 100.';
        }
        if ($errors !== []) {
            $user['display_name'] = $display;
            $user['class_name'] = $class;
            $user['race'] = $race;
            $user['level'] = $levelRaw;
            return $this->html(View::profile($user, $ip, $csrf, $errors, null), 422);
        }
        $stmt = $this->db->prepare(
            'UPDATE passenger SET display_name = :display_name, level = :level, class_name = :class_name, race = :race WHERE id = :id'
        );
        $stmt->execute([
            'display_name' => $display,
            'level' => $level,
            'class_name' => $class,
            'race' => $race,
            'id' => (int) $user['id'],
        ]);
        $session['flash'] = 'Profile saved.';
        return $this->redirect('/profile');
    }

    /** @param array<string, mixed> $session */
    private function currentUser(array $session): ?array
    {
        $id = $session['user_id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM passenger WHERE id = :id');
        $stmt->execute(['id' => (int) $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM passenger')->fetchColumn();
    }

    private function taken(string $username, string $email): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM passenger WHERE username = :username OR email = :email');
        $stmt->execute(['username' => $username, 'email' => $email]);
        return $stmt->fetch() !== false;
    }

    /** @return list<array<string, mixed>> */
    private function roster(bool $admin): array
    {
        $columns = $admin
            ? 'display_name, level, class_name, race, created_at, email'
            : 'display_name, level, class_name, race, created_at';
        $rows = $this->db->query('SELECT ' . $columns . ' FROM passenger ORDER BY id')->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $user */
    private function isAdmin(array $user): bool
    {
        return str_contains((string) ($user['roles'] ?? ''), 'ROLE_ADMIN');
    }

    /** @param array<string, mixed> $session */
    private function takeFlash(array &$session): ?string
    {
        $flash = $session['flash'] ?? null;
        unset($session['flash']);
        return is_string($flash) && $flash !== '' ? $flash : null;
    }

    /** @param array<string, mixed> $post */
    private function csrfOk(array $post, string $csrf): bool
    {
        $sent = $post['_csrf'] ?? '';
        return is_string($sent) && hash_equals($csrf, $sent);
    }

    /** @param array<string, mixed> $post */
    private function str(array $post, string $key): string
    {
        $value = $post[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function html(string $body, int $status = 200): Response
    {
        return new Response($status, $body, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function plain(int $status, string $body): Response
    {
        return new Response($status, $body, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function redirect(string $to): Response
    {
        return new Response(302, '', ['Location' => $to]);
    }
}
