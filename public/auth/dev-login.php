<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\DevAuthService;
use App\Auth\SessionManager;
use App\Config\Database;
use App\View\Layout;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /staff-login.php');
    exit;
}

$email = (string) ($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');

try {
    SessionManager::verifyCsrfOrFail($_POST['_csrf'] ?? null);

    $devAuth = new DevAuthService(Database::getConnection());
    $user = $devAuth->authenticate($email, $password);

    SessionManager::login($user);
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
} catch (Throwable $e) {
    SessionManager::setFlash('staff_login_error', Layout::safeErrorMessage($e, 'Sign in failed. Please try again.'));
    header('Location: /staff-login.php');
    exit;
}
