<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Validator;
use App\Config\Env;
use PDO;
use RuntimeException;

final class AdminService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllUsers(): array
    {
        return $this->pdo->query(
            'SELECT id, email, name, role, roll_number, is_active, created_at FROM users ORDER BY role ASC, name ASC'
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

    public function createUser(string $email, string $name, string $role, ?string $rollNumber = null): int
    {
        $email = strtolower(trim($email));
        $name = trim($name);
        $allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in') ?? 'rguktsklm.ac.in';

        if (!Validator::isAllowedEmail($email, $allowedDomain)) {
            throw new RuntimeException('Only @' . $allowedDomain . ' accounts are allowed.');
        }

        if ($name === '') {
            throw new RuntimeException('Name is required.');
        }

        if (!in_array($role, ['student', 'coordinator', 'management', 'admin'], true)) {
            throw new RuntimeException('Invalid role.');
        }

        $normalizedRoll = null;
        if ($role === 'student') {
            if ($rollNumber === null || !Validator::isValidRollNumber($rollNumber)) {
                throw new RuntimeException('Valid student roll number (SXXYYYY) is required.');
            }
            $normalizedRoll = Validator::normalizeRollNumber($rollNumber);
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (email, name, role, roll_number, is_active) VALUES (:email, :name, :role, :roll_number, 1)'
        );
        $stmt->execute([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'roll_number' => $normalizedRoll,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function setUserActive(int $userId, bool $isActive): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute([
            'active' => $isActive ? 1 : 0,
            'id' => $userId,
        ]);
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
        if ($name === '') {
            throw new RuntimeException('Department name is required.');
        }

        $stmt = $this->pdo->prepare('INSERT INTO departments (name, coordinator_id, is_active) VALUES (:name, :coordinator_id, 1)');
        $stmt->execute([
            'name' => $name,
            'coordinator_id' => $coordinatorId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateDepartment(int $departmentId, string $name, ?int $coordinatorId, bool $isActive): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new RuntimeException('Department name is required.');
        }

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
}
