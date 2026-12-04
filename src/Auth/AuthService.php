<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Env;
use PDO;
use RuntimeException;

final class AuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Find an active user by email. Returns null if not registered yet.
     *
     * @return array<string, mixed>|null
     */
    public function findUserByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, email, name, role, roll_number, is_active FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => strtolower(trim($email))]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    /**
     * Authenticate an active user by verified Google email.
     * Emails starting with 's' on the allowed domain are auto-registered as students by default.
     *
     * @return array<string, mixed>
     */
    public function authenticateWithVerifiedEmail(string $email, ?string $displayName = null): array
    {
        $normalizedEmail = strtolower(trim($email));
        $allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in') ?? 'rguktsklm.ac.in';
        if (!Validator::isAllowedEmail($normalizedEmail, $allowedDomain)) {
            throw new RuntimeException('Only @' . $allowedDomain . ' accounts are allowed.');
        }

        $user = $this->findUserByEmail($normalizedEmail);
        if ($user === null) {
            if (!Validator::isDefaultStudentEmail($normalizedEmail, $allowedDomain)) {
                throw new RuntimeException('Account not registered. Please contact IT Admin.');
            }

            $user = $this->createDefaultStudent($normalizedEmail, $displayName);
        }

        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('Your account is inactive. Please contact IT Admin.');
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function createDefaultStudent(string $normalizedEmail, ?string $displayName): array
    {
        $localPart = explode('@', $normalizedEmail)[0];
        $name = trim((string) $displayName);
        if ($name === '') {
            $name = strtoupper($localPart);
        }

        $rollNumber = Validator::isValidRollNumber($localPart)
            ? Validator::normalizeRollNumber($localPart)
            : null;

        $stmt = $this->pdo->prepare(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES (:email, :name, 'student', :roll_number, 1)"
        );
        $stmt->execute([
            'email' => $normalizedEmail,
            'name' => $name,
            'roll_number' => $rollNumber,
        ]);

        $user = $this->findUserByEmail($normalizedEmail);
        if ($user === null) {
            throw new RuntimeException('Failed to create student account.');
        }

        return $user;
    }

    public static function dashboardPathForRole(string $role): string
    {
        return match ($role) {
            'student' => '/student/dashboard.php',
            'coordinator' => '/coordinator/dashboard.php',
            'management' => '/management/dashboard.php',
            'admin' => '/admin/dashboard.php',
            default => '/login.php',
        };
    }
}
