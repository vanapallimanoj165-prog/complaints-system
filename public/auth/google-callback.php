<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\GoogleTokenVerifier;
use App\Auth\SessionManager;
use App\Config\Database;
use App\View\Layout;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login.php');
    exit;
}

$credential = (string) ($_POST['credential'] ?? '');

try {
    SessionManager::verifyCsrfOrFail($_POST['_csrf'] ?? null);

    $verifier = new GoogleTokenVerifier();
    $claims = $verifier->verify($credential);

    $authService = new AuthService(Database::getConnection());
    $user = $authService->authenticateWithVerifiedEmail($claims['email'], $claims['name']);

    SessionManager::login($user);
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
} catch (Throwable $e) {
    SessionManager::setFlash('login_error', Layout::safeErrorMessage($e, 'Google sign-in failed. Please try again.'));
    header('Location: /login.php');
    exit;
}
