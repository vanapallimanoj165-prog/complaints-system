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
     * Authenticate a pre-registered, active user by verified Google email.
     *
     * @return array<string, mixed>
     */
    public function authenticateWithVerifiedEmail(string $email): array
    {
        $allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in') ?? 'rguktsklm.ac.in';
        if (!Validator::isAllowedEmail($email, $allowedDomain)) {
            throw new RuntimeException('Only @' . $allowedDomain . ' accounts are allowed.');
        }

        $user = $this->findUserByEmail($email);
        if ($user === null) {
            throw new RuntimeException('Account not registered. Please contact IT Admin.');
        }

        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('Your account is inactive. Please contact IT Admin.');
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
