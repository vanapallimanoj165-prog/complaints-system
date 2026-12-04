<?php

declare(strict_types=1);

namespace App\Config;

use Dotenv\Dotenv;

final class Env
{
    private static bool $loaded = false;

    public static function load(?string $rootDir = null): void
    {
        if (self::$loaded) {
            return;
        }

        $rootDir ??= dirname(__DIR__, 2);
        if (file_exists($rootDir . '/.env')) {
            Dotenv::createImmutable($rootDir)->safeLoad();
        }
        self::$loaded = true;

        if (PHP_SAPI !== 'cli') {
            $debug = ($_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG')) === 'true';
            ini_set('display_errors', $debug ? '1' : '0');
            ini_set('log_errors', '1');
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return (string) $value;
    }
}
