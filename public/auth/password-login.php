<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\PasswordAuthService;
use App\Auth\SessionManager;
use App\Config\Database;
use App\View\Layout;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /staff-login.php');
    exit;
}

SessionManager::start();

$attempts = $_SESSION['_login_attempts'] ?? ['count' => 0, 'reset_at' => time() + 300];
if (time() > (int) ($attempts['reset_at'] ?? 0)) {
    $attempts = ['count' => 0, 'reset_at' => time() + 300];
}
if ((int) ($attempts['count'] ?? 0) >= 5) {
    SessionManager::setFlash('staff_login_error', 'Too many failed login attempts. Please wait a few minutes and try again.');
    header('Location: /staff-login.php');
    exit;
}

$email = (string) ($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');

try {
    SessionManager::verifyCsrfOrFail($_POST['_csrf'] ?? null);

    $auth = new PasswordAuthService(Database::getConnection());
    $user = $auth->authenticate($email, $password);

    unset($_SESSION['_login_attempts']);
    SessionManager::login($user);
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
} catch (Throwable $e) {
    $attempts['count'] = (int) ($attempts['count'] ?? 0) + 1;
    $_SESSION['_login_attempts'] = $attempts;
    SessionManager::setFlash('staff_login_error', Layout::safeErrorMessage($e, 'Sign in failed. Please try again.'));
    header('Location: /staff-login.php');
    exit;
}
