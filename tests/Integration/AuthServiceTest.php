<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Auth\AuthService;
use App\Config\Database;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AuthServiceTest extends TestCase
{
    private PDO $pdo;
    private AuthService $authService;

    protected function setUp(): void
    {
        Database::resetConnection();
        $this->pdo = Database::getConnection();
        $this->pdo->beginTransaction();
        $this->authService = new AuthService($this->pdo);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testPreRegisteredUserLogsIn(): void
    {
        $email = 's220999@rguktsklm.ac.in';
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES (:email, 'Test Student', 'student', 'S220999', 1)"
        );
        $stmt->execute(['email' => $email]);

        $user = $this->authService->authenticateWithVerifiedEmail($email);
        $this->assertSame('student', $user['role']);
        $this->assertSame('S220999', $user['roll_number']);
    }

    public function testUnregisteredUserIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Account not registered. Please contact IT Admin.');
        $this->authService->authenticateWithVerifiedEmail('unknown@rguktsklm.ac.in');
    }

    public function testUnregisteredStudentEmailStartingWithSIsAutoRegistered(): void
    {
        $email = 's220888@rguktsklm.ac.in';
        $user = $this->authService->authenticateWithVerifiedEmail($email, 'Auto Student');

        $this->assertSame($email, $user['email']);
        $this->assertSame('Auto Student', $user['name']);
        $this->assertSame('student', $user['role']);
        $this->assertSame('S220888', $user['roll_number']);
        $this->assertSame(1, (int) $user['is_active']);

        $other = $this->authService->authenticateWithVerifiedEmail('s.custom@rguktsklm.ac.in');
        $this->assertSame('student', $other['role']);
        $this->assertNull($other['roll_number']);
        $this->assertSame('S.CUSTOM', $other['name']);
    }

    public function testInactiveUserIsRejected(): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (email, name, role, is_active) VALUES ('inactive@rguktsklm.ac.in', 'Inactive', 'coordinator', 0)"
        );
        $stmt->execute();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Your account is inactive.');
        $this->authService->authenticateWithVerifiedEmail('inactive@rguktsklm.ac.in');
    }
}
