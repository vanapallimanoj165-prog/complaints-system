<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\GoogleTokenVerifier;
use App\Auth\SessionManager;
use App\Config\Database;
use Throwable;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login.php');
    exit;
}

$credential = (string) ($_POST['credential'] ?? '');

try {
    $verifier = new GoogleTokenVerifier();
    $claims = $verifier->verify($credential);

    $authService = new AuthService(Database::getConnection());
    $user = $authService->authenticateWithVerifiedEmail($claims['email'], $claims['name']);

    SessionManager::login($user);
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
} catch (Throwable $e) {
    header('Location: /login.php?error=' . urlencode($e->getMessage()));
    exit;
}
