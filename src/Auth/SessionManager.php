<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Env;
use RuntimeException;

final class SessionManager
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || str_starts_with((string) Env::get('APP_URL', ''), 'https://');

            session_start([
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                'cookie_secure' => $isHttps,
                'use_strict_mode' => true,
            ]);
        }
    }

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verifyCsrfOrFail(?string $token): void
    {
        $expected = self::csrfToken();
        if ($token === null || $token === '' || !hash_equals($expected, $token)) {
            throw new RuntimeException('Invalid or expired security token. Please refresh and try again.');
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        self::start();
        session_regenerate_id(true);
        self::refreshUser($user);
        $_SESSION['last_activity'] = time();
    }

    /**
     * Update cached user claims in the active session without regenerating ID.
     *
     * @param array<string, mixed> $user
     */
    public static function refreshUser(array $user): void
    {
        self::start();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'name' => (string) $user['name'],
            'role' => (string) $user['role'],
            'roll_number' => $user['roll_number'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        self::start();
        if (!isset($_SESSION['user'])) {
            return null;
        }

        $timeout = (int) Env::get('SESSION_LIFETIME_SECONDS', '1800');
        $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
        if ($timeout > 0 && $lastActivity > 0 && (time() - $lastActivity) > $timeout) {
            self::logout();
            self::setFlash('login_error', 'Your session expired due to inactivity. Please sign in again.');
            return null;
        }

        $_SESSION['last_activity'] = time();
        return $_SESSION['user'];
    }

    public static function setFlash(string $key, string $message): void
    {
        self::start();
        $_SESSION['_flash'][$key] = $message;
    }

    public static function getFlash(string $key): ?string
    {
        self::start();
        $message = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($message) ? $message : null;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => 'Lax',
                ]
            );
        }
        session_destroy();
    }
}
