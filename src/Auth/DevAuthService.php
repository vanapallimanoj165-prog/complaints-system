<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Env;
use PDO;
use RuntimeException;

final class DevAuthService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ?string $accountsFile = null
    ) {
    }

    /**
     * Authenticate using gitignored dev-accounts.json (only allowed in development).
     *
     * @return array<string, mixed>
     */
    public function authenticate(string $email, string $password): array
    {
        if (Env::get('APP_ENV', 'production') !== 'development') {
            throw new RuntimeException('Development login is disabled outside development environment.');
        }

        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            throw new RuntimeException('Email and password are required.');
        }

        // First check database-stored password_hash (for accounts created via IT Admin)
        $dbStmt = $this->pdo->prepare(
            'SELECT id, email, name, role, roll_number, password_hash, is_active FROM users WHERE email = :email LIMIT 1'
        );
        $dbStmt->execute(['email' => $normalizedEmail]);
        $dbUser = $dbStmt->fetch();
        if ($dbUser && !empty($dbUser['password_hash'])) {
            if (!password_verify($password, (string) $dbUser['password_hash'])) {
                throw new RuntimeException('Invalid credentials.');
            }
            if ((int) $dbUser['is_active'] !== 1) {
                throw new RuntimeException('Your account is inactive. Please contact IT Admin.');
            }
            unset($dbUser['password_hash']);
            return $dbUser;
        }

        $file = $this->accountsFile ?? (dirname(__DIR__, 2) . '/dev-accounts.json');
        if (!is_file($file)) {
            throw new RuntimeException('Dev accounts file not found.');
        }

        $data = json_decode((string) file_get_contents($file), true);
        $accounts = is_array($data['accounts'] ?? null) ? $data['accounts'] : [];

        $matched = null;
        foreach ($accounts as $account) {
            if (!is_array($account)) {
                continue;
            }
            if (strtolower(trim((string) ($account['email'] ?? ''))) === $normalizedEmail) {
                $matched = $account;
                break;
            }
        }

        if ($matched === null || !hash_equals((string) ($matched['password'] ?? ''), $password)) {
            throw new RuntimeException('Invalid development credentials.');
        }

        $authService = new AuthService($this->pdo);
        $user = $authService->findUserByEmail($normalizedEmail);
        if ($user === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (email, name, role, is_active) VALUES (:email, :name, :role, 1)'
            );
            $stmt->execute([
                'email' => $normalizedEmail,
                'name' => trim((string) ($matched['name'] ?? $normalizedEmail)),
                'role' => (string) ($matched['role'] ?? 'student'),
            ]);
            $user = $authService->findUserByEmail($normalizedEmail);
        }

        if ($user === null) {
            throw new RuntimeException('Failed to load development user.');
        }

        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('Your account is inactive. Please contact IT Admin.');
        }

        return $user;
    }
}
