<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Admin\AdminService;
use App\Auth\DevAuthService;
use App\Config\Database;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DevAuthServiceTest extends TestCase
{
    private PDO $pdo;
    private ?string $originalAppEnv;

    protected function setUp(): void
    {
        Database::resetConnection();
        $this->pdo = Database::getConnection();
        $this->pdo->beginTransaction();
        $this->originalAppEnv = $_ENV['APP_ENV'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        if ($this->originalAppEnv !== null) {
            $_ENV['APP_ENV'] = $this->originalAppEnv;
        }
    }

    public function testRejectsLoginOutsideDevelopmentEnvironment(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $service = new DevAuthService($this->pdo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Development login is disabled');
        $service->authenticate('admin@rguktsklm.ac.in', 'Admin@123');
    }

    public function testAuthenticatesDatabaseUserWithPasswordHash(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $adminService = new AdminService($this->pdo);
        $adminService->createUser('dev.admin@rguktsklm.ac.in', 'Dev Admin', 'admin', null, 'Pass@123');

        $service = new DevAuthService($this->pdo);
        $user = $service->authenticate('dev.admin@rguktsklm.ac.in', 'Pass@123');

        $this->assertSame('admin', $user['role']);
        $this->assertSame('dev.admin@rguktsklm.ac.in', $user['email']);
        $this->assertArrayNotHasKey('password_hash', $user);
    }

    public function testRejectsWrongPasswordForDatabaseUser(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $adminService = new AdminService($this->pdo);
        $adminService->createUser('dev.mgmt@rguktsklm.ac.in', 'Dev Mgmt', 'management', null, 'Correct@123');

        $service = new DevAuthService($this->pdo);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid credentials.');
        $service->authenticate('dev.mgmt@rguktsklm.ac.in', 'WrongPass');
    }

    public function testRejectsInactiveDatabaseUser(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $adminService = new AdminService($this->pdo);
        $userId = $adminService->createUser('dev.inactive@rguktsklm.ac.in', 'Inactive', 'coordinator', null, 'Pass@123');
        $adminService->setUserActive($userId, false);

        $service = new DevAuthService($this->pdo);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Your account is inactive.');
        $service->authenticate('dev.inactive@rguktsklm.ac.in', 'Pass@123');
    }

    public function testAuthenticatesUsingJsonAccountsFileAndAutoCreatesUser(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $tmpFile = tempnam(sys_get_temp_dir(), 'dev_acc_');
        file_put_contents($tmpFile, json_encode([
            'accounts' => [
                [
                    'email' => 'json.coord@rguktsklm.ac.in',
                    'password' => 'Json@123',
                    'name' => 'JSON Coord',
                    'role' => 'coordinator',
                ],
            ],
        ]));

        try {
            $service = new DevAuthService($this->pdo, $tmpFile);
            $user = $service->authenticate('json.coord@rguktsklm.ac.in', 'Json@123');
            $this->assertSame('coordinator', $user['role']);
            $this->assertSame('JSON Coord', $user['name']);
        } finally {
            @unlink($tmpFile);
        }
    }
}
