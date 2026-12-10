<?php
declare(strict_types=1);

namespace App\Core;

/** Thin session wrapper: login state, flash messages and CSRF tokens. */
final class Session
{
    private const IDLE_SECONDS = 28800;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('washhub');
            ini_set('session.use_strict_mode', '1');           // refuse session ids the server did not create
            ini_set('session.use_only_cookies', '1');
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'path'     => '/',
                'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            ]);
            session_start();
            // Sign out after 8 hours of inactivity.
            if (isset($_SESSION['last_seen']) && time() - (int) $_SESSION['last_seen'] > self::IDLE_SECONDS) {
                $_SESSION = [];
                session_regenerate_id(true);
            }
            $_SESSION['last_seen'] = time();
        }
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return array<int, array{type:string,message:string}> */
    public static function pullFlash(): array
    {
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $messages;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        return is_string($token) && hash_equals(self::csrfToken(), $token);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                                           'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?: 'Lax']);
        }
        session_destroy();
    }
}
