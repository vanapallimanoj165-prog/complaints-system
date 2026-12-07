<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Database;
use App\View\Layout;
use Throwable;

final class AuthMiddleware
{
    /**
     * Ensure the user is logged in and still active in DB; otherwise redirect to login.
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

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'SELECT id, email, name, role, roll_number, is_active FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => (int) $user['id']]);
            $dbUser = $stmt->fetch();

            if (!$dbUser || (int) $dbUser['is_active'] !== 1) {
                SessionManager::logout();
                SessionManager::setFlash('login_error', 'Your account is inactive or no longer available. Please contact IT Admin.');
                header('Location: /login.php');
                exit;
            }

            SessionManager::refreshUser($dbUser);
            return SessionManager::user() ?? $dbUser;
        } catch (Throwable $e) {
            error_log('AuthMiddleware DB check failed: ' . $e->getMessage());
            Layout::renderErrorPage(503, 'Service Unavailable', 'Unable to verify your session right now. Please try again shortly.');
        }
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
            Layout::renderErrorPage(403, 'Access Denied', 'You do not have permission to access this page.', $user);
        }
        return $user;
    }
}
