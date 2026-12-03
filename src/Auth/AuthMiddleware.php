<?php

declare(strict_types=1);

namespace App\Auth;

final class AuthMiddleware
{
    /**
     * Ensure the user is logged in; otherwise redirect to login.
     *
     * @return array<string, mixed>
     */
    public static function requireAuth(): array
    {
        $user = SessionManager::user();
        if ($user === null) {
            header('Location: /login.php');
            exit;
        }
        return $user;
    }

    /**
     * Ensure the logged-in user has one of the allowed roles.
     *
     * @param string[] $allowedRoles
     * @return array<string, mixed>
     */
    public static function requireRole(array $allowedRoles): array
    {
        $user = self::requireAuth();
        if (!in_array($user['role'], $allowedRoles, true)) {
            http_response_code(403);
            echo '403 Forbidden: You do not have permission to access this page.';
            exit;
        }
        return $user;
    }
}
