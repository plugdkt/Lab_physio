<?php
declare(strict_types=1);

/**
 * Cookie-based authentication compatible with SSP_UP frontend (index.html + db-shim.js).
 *
 * Password hashing matches existing SSP_UP records:
 *   SHA-256(salt + ':' + password) lowercase hex (64 chars)
 * and also supports PHP password_hash() (bcrypt/argon2) if upgraded later.
 */
final class Auth
{
    /** @var Db */
    private $db;

    /** @var string */
    private $secret;

    /** @var string */
    private $cookieName;

    /** @var int */
    private $cookieTtl;

    /** @var bool */
    private $cookieSecure;

    /** @param array<string,mixed> $cfg */
    public function __construct(Db $db, array $cfg)
    {
        $this->db = $db;
        $this->secret = (string)($cfg['cookie_secret'] ?? '');
        $this->cookieName = (string)($cfg['cookie_name'] ?? 'ssp_up_auth');
        $this->cookieTtl = (int)($cfg['cookie_ttl'] ?? 604800);

        $sec = $cfg['cookie_secure'] ?? 'auto';
        if ($sec === 'auto') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
                || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            $this->cookieSecure = $https;
        } else {
            $this->cookieSecure = (bool)$sec;
        }
    }

    /**
     * Load all users from AppDoc (Col = 'users'), keyed by TeacherId.
     * @return array<string,array<string,mixed>>
     */
    public function loadUsers(): array
    {
        $users = [];
        foreach ($this->db->getDocsByCol('users') as $row) {
            $u = json_decode($row['Json'], true);
            if (!is_array($u)) {
                continue;
            }
            $id = (string)($u['teacher'] ?? $row['DocId']);
            $users[$id] = [
                'id'   => $id,
                'user' => (string)($u['user'] ?? ''),
                'hash' => (string)($u['hash'] ?? ''),
                'salt' => (string)($u['salt'] ?? ''),
                'role' => (string)($u['role'] ?? 'teacher'),
            ];
        }
        return $users;
    }

    /**
     * Login is required once at least one admin has a username and password hash.
     */
    public function isLoginRequired(?array $users = null): bool
    {
        $users = $users ?? $this->loadUsers();
        foreach ($users as $u) {
            if ($u['role'] === 'admin' && $u['hash'] !== '' && $u['user'] !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Verify password against a user record (constant-time).
     * @param array<string,mixed> $u
     */
    public static function verifyPassword(array $u, string $password): bool
    {
        $hash = (string)($u['hash'] ?? '');
        if ($hash === '' || $hash === '*') {
            return false;
        }
        // Support modern password_hash() format if present
        if (strpos($hash, '$2y$') === 0 || strpos($hash, '$argon2') === 0) {
            return password_verify($password, $hash);
        }
        // Existing SSP_UP format: SHA-256(salt + ':' + password)
        $salt = (string)($u['salt'] ?? '');
        $calc = hash('sha256', $salt . ':' . $password);
        return hash_equals(strtolower($hash), $calc);
    }

    /**
     * Generate salt + SHA-256 hash compatible with AppUser.PasswordHash CHAR(64).
     * @return array{salt:string,hash:string}
     */
    public static function hashPassword(string $password): array
    {
        $salt = bin2hex(random_bytes(16));
        $hash = hash('sha256', $salt . ':' . $password);
        return ['salt' => $salt, 'hash' => $hash];
    }

    /**
     * Return currently authenticated user from signed cookie (re-validated against DB), or null.
     * @return array{id:string,user:string,role:string}|null
     */
    public function currentUser(?array $users = null): ?array
    {
        $raw = $_COOKIE[$this->cookieName] ?? '';
        if (!is_string($raw) || $raw === '' || $this->secret === '') {
            return null;
        }
        $parts = explode('.', $raw, 2);
        if (count($parts) !== 2) {
            return null;
        }
        [$b64, $sig] = $parts;
        $expected = hash_hmac('sha256', $b64, $this->secret);
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $json = base64_decode(strtr($b64, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        $payload = json_decode($json, true);
        if (!is_array($payload) || empty($payload['id']) || empty($payload['exp'])) {
            return null;
        }
        if ((int)$payload['exp'] < time()) {
            return null;
        }

        $users = $users ?? $this->loadUsers();
        $id = (string)$payload['id'];
        if (!isset($users[$id]) || $users[$id]['hash'] === '') {
            return null;
        }
        return [
            'id'   => $id,
            'user' => $users[$id]['user'],
            'role' => $users[$id]['role'],
        ];
    }

    public function isAdmin(?array $users = null): bool
    {
        $users = $users ?? $this->loadUsers();
        if (!$this->isLoginRequired($users)) {
            return true;
        }
        $me = $this->currentUser($users);
        return $me !== null && $me['role'] === 'admin';
    }

    public function setLoginCookie(string $teacherId): void
    {
        $payload = json_encode([
            'id'  => $teacherId,
            'exp' => time() + $this->cookieTtl,
        ], JSON_UNESCAPED_UNICODE);

        $b64 = rtrim(strtr(base64_encode((string)$payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $b64, $this->secret);
        $val = $b64 . '.' . $sig;

        $this->sendCookie($val, time() + $this->cookieTtl);
    }

    public function clearLoginCookie(): void
    {
        $this->sendCookie('', time() - 3600);
    }

    private function sendCookie(string $value, int $expires): void
    {
        // Determine cookie path relative to the app root (one level above /api)
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'));
        $appPath = preg_replace('#/api$#', '', rtrim($scriptDir, '/'));
        if ($appPath === '' || $appPath === null) {
            $appPath = '/';
        } else {
            $appPath .= '/';
        }

        setcookie($this->cookieName, $value, [
            'expires'  => $expires,
            'path'     => $appPath,
            'secure'   => $this->cookieSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Authenticate by username & password. Returns user array or null.
     * @return array{id:string,user:string,role:string}|null
     */
    public function login(string $username, string $password): ?array
    {
        $un = strtolower(trim($username));
        if ($un === '' || $password === '') {
            return null;
        }
        $users = $this->loadUsers();
        foreach ($users as $u) {
            if (strtolower($u['user']) === $un && self::verifyPassword($u, $password)) {
                $this->setLoginCookie($u['id']);
                return [
                    'id'   => $u['id'],
                    'user' => $u['user'],
                    'role' => $u['role'],
                ];
            }
        }
        // Small delay to slow down brute-force attempts
        usleep(250000);
        return null;
    }

    /**
     * Verify password against any admin user (used to unlock locked terms).
     */
    public function verifyAnyAdmin(string $password): bool
    {
        if ($password === '') {
            return false;
        }
        foreach ($this->loadUsers() as $u) {
            if ($u['role'] === 'admin' && self::verifyPassword($u, $password)) {
                return true;
            }
        }
        usleep(250000);
        return false;
    }
}
