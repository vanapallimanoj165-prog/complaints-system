<?php

declare(strict_types=1);

namespace App\Auth;

use PDO;
use RuntimeException;

final class PasswordAuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Authenticate a database user using email and password_hash.
     *
     * @return array<string, mixed>
     */
    public function authenticate(string $email, string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            throw new RuntimeException('Email and password are required.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, email, name, role, roll_number, password_hash, is_active FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $normalizedEmail]);
        $user = $stmt->fetch();

        if (!$user || empty($user['password_hash']) || !password_verify($password, (string) $user['password_hash'])) {
            throw new RuntimeException('Invalid email or password.');
        }

        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('Your account is inactive. Please contact IT Admin.');
        }

        unset($user['password_hash']);
        return $user;
    }
}
