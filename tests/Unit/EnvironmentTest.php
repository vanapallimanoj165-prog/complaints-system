<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testPhpVersionIsSupported(): void
    {
        $this->assertGreaterThanOrEqual('8.2.0', PHP_VERSION);
    }

    public function testTestingEnvironmentIsLoaded(): void
    {
        $this->assertSame('testing', $_ENV['APP_ENV'] ?? getenv('APP_ENV'));
        $this->assertSame('complaints_test', $_ENV['DB_NAME'] ?? getenv('DB_NAME'));
    }
}
