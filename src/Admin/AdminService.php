<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Validator;
use App\Config\Env;
use PDO;
use RuntimeException;

final class AdminService
{
    public const COORDINATOR_ALLOWED_DEPARTMENTS = ['Electrical', 'Plumbing', 'Housekeeping'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function isCoordinatorAllowedDepartment(string $departmentName): bool
    {
        $normalized = strtolower(trim($departmentName));
        foreach (self::COORDINATOR_ALLOWED_DEPARTMENTS as $allowed) {
            if ($normalized === strtolower($allowed)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllUsers(): array
    {
        return $this->pdo->query(
            'SELECT id, email, name, role, roll_number, (password_hash IS NOT NULL) AS has_password, is_active, created_at FROM users ORDER BY role ASC, name ASC'
        )->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getActiveCoordinators(): array
    {
        return $this->pdo->query(
            "SELECT id, name, email FROM users WHERE role = 'coordinator' AND is_active = 1 ORDER BY name ASC"
        )->fetchAll();
    }

    public function createUser(
        string $email,
        string $name,
        string $role,
        ?string $rollNumber = null,
        ?string $password = null
    ): int {
        $email = strtolower(trim($email));
        $name = trim($name);
        $allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in') ?? 'rguktsklm.ac.in';

        if (!Validator::isAllowedEmail($email, $allowedDomain)) {
            throw new RuntimeException('Only @' . $allowedDomain . ' accounts are allowed.');
        }

        if (mb_strlen($email) > 255) {
            throw new RuntimeException('Email must be 255 characters or fewer.');
        }

        if ($name === '' || mb_strlen($name) > 255) {
            throw new RuntimeException('Name is required and must be 255 characters or fewer.');
        }

        if (!in_array($role, ['student', 'coordinator', 'management', 'admin'], true)) {
            throw new RuntimeException('Invalid role.');
        }

        $existingEmailStmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $existingEmailStmt->execute(['email' => $email]);
        if ($existingEmailStmt->fetch()) {
            throw new RuntimeException('A user with this email already exists.');
        }

        $normalizedRoll = null;
        if ($role === 'student') {
            if ($rollNumber === null || !Validator::isValidRollNumber($rollNumber)) {
                throw new RuntimeException('Valid student roll number (SXXYYYY) is required.');
            }
            $normalizedRoll = Validator::normalizeRollNumber($rollNumber);
            $existingRollStmt = $this->pdo->prepare('SELECT id FROM users WHERE roll_number = :roll LIMIT 1');
            $existingRollStmt->execute(['roll' => $normalizedRoll]);
            if ($existingRollStmt->fetch()) {
                throw new RuntimeException('A student with this roll number already exists.');
            }
        }

        $passwordHash = $role === 'student' ? null : $this->hashPasswordOrNull($password);

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (email, name, role, roll_number, password_hash, is_active) VALUES (:email, :name, :role, :roll_number, :password_hash, 1)'
        );
        $stmt->execute([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'roll_number' => $normalizedRoll,
            'password_hash' => $passwordHash,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function setUserPassword(int $userId, string $password): void
    {
        $userStmt = $this->pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
        $userStmt->execute(['id' => $userId]);
        $user = $userStmt->fetch();
        if (!$user) {
            throw new RuntimeException('User not found.');
        }
        if ($user['role'] === 'student') {
            throw new RuntimeException('Students sign in with Google and do not use passwords.');
        }

        $passwordHash = $this->hashPasswordOrNull($password, true);
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute([
            'password_hash' => $passwordHash,
            'id' => $userId,
        ]);
    }

    private function hashPasswordOrNull(?string $password, bool $required = false): ?string
    {
        if ($password === null || trim($password) === '') {
            if ($required) {
                throw new RuntimeException('Password is required.');
            }
            return null;
        }

        if (strlen($password) < 6) {
            throw new RuntimeException('Password must be at least 6 characters.');
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }

    public function setUserActive(int $userId, bool $isActive, ?int $actorUserId = null): void
    {
        if (!$isActive && $actorUserId !== null && $userId === $actorUserId) {
            throw new RuntimeException('You cannot deactivate your own account.');
        }

        $check = $this->pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $check->execute(['id' => $userId]);
        if (!$check->fetch()) {
            throw new RuntimeException('User not found.');
        }

        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute([
            'active' => $isActive ? 1 : 0,
            'id' => $userId,
        ]);

        if (!$isActive) {
            $clearDept = $this->pdo->prepare('UPDATE departments SET coordinator_id = NULL WHERE coordinator_id = :id');
            $clearDept->execute(['id' => $userId]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllDepartments(): array
    {
        return $this->pdo->query(
            'SELECT d.id, d.name, d.coordinator_id, d.is_active, u.name AS coordinator_name
             FROM departments d
             LEFT JOIN users u ON u.id = d.coordinator_id
             ORDER BY d.name ASC'
        )->fetchAll();
    }

    public function createDepartment(string $name, ?int $coordinatorId = null): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Department name is required and must be 100 characters or fewer.');
        }

        $dupStmt = $this->pdo->prepare('SELECT id FROM departments WHERE name = :name LIMIT 1');
        $dupStmt->execute(['name' => $name]);
        if ($dupStmt->fetch()) {
            throw new RuntimeException('A department with this name already exists.');
        }

        $this->assertValidCoordinator($coordinatorId, $name);

        $stmt = $this->pdo->prepare('INSERT INTO departments (name, coordinator_id, is_active) VALUES (:name, :coordinator_id, 1)');
        $stmt->execute([
            'name' => $name,
            'coordinator_id' => $coordinatorId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Create a new coordinator account (with email & password) and a department assigned to them.
     */
    public function createDepartmentWithCoordinator(
        string $departmentName,
        string $coordinatorEmail,
        string $coordinatorName,
        string $coordinatorPassword
    ): int {
        $departmentName = trim($departmentName);
        if ($departmentName === '') {
            throw new RuntimeException('Department name is required.');
        }

        if (trim($coordinatorPassword) === '') {
            throw new RuntimeException('Coordinator password is required.');
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $coordinatorId = $this->createUser(
                $coordinatorEmail,
                $coordinatorName,
                'coordinator',
                null,
                $coordinatorPassword
            );
            $departmentId = $this->createDepartment($departmentName, $coordinatorId);

            if ($startedTx) {
                $this->pdo->commit();
            }

            return $departmentId;
        } catch (\Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateDepartment(int $departmentId, string $name, ?int $coordinatorId, bool $isActive): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Department name is required and must be 100 characters or fewer.');
        }

        $existsStmt = $this->pdo->prepare('SELECT id FROM departments WHERE id = :id LIMIT 1');
        $existsStmt->execute(['id' => $departmentId]);
        if (!$existsStmt->fetch()) {
            throw new RuntimeException('Department not found.');
        }

        $dupStmt = $this->pdo->prepare('SELECT id FROM departments WHERE name = :name AND id != :id LIMIT 1');
        $dupStmt->execute(['name' => $name, 'id' => $departmentId]);
        if ($dupStmt->fetch()) {
            throw new RuntimeException('A department with this name already exists.');
        }

        $this->assertValidCoordinator($coordinatorId, $name);

        $stmt = $this->pdo->prepare(
            'UPDATE departments SET name = :name, coordinator_id = :coordinator_id, is_active = :is_active WHERE id = :id'
        );
        $stmt->execute([
            'name' => $name,
            'coordinator_id' => $coordinatorId,
            'is_active' => $isActive ? 1 : 0,
            'id' => $departmentId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecentNotifications(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT n.id, n.complaint_id, n.recipient_email, n.event_type, n.subject, n.status, n.error_message, n.created_at, n.sent_at,
                    c.token AS complaint_token
             FROM notifications n
             INNER JOIN complaints c ON c.id = n.complaint_id
             ORDER BY n.id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function assertValidCoordinator(?int $coordinatorId, string $departmentName): void
    {
        if ($coordinatorId === null) {
            return;
        }

        if (!self::isCoordinatorAllowedDepartment($departmentName)) {
            throw new RuntimeException('Coordinators can only be appointed for Electrical, Plumbing, or Housekeeping departments.');
        }

        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE id = :id AND role = 'coordinator' AND is_active = 1 LIMIT 1");
        $stmt->execute(['id' => $coordinatorId]);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Selected coordinator is invalid or inactive.');
        }
    }
}
