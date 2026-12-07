<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $user = SessionManager::user();
    $target = $user !== null ? AuthService::dashboardPathForRole((string) $user['role']) : '/login.php';
    header('Location: ' . $target);
    exit;
}

try {
    SessionManager::verifyCsrfOrFail($_POST['_csrf'] ?? null);
    SessionManager::logout();
} catch (Throwable) {
    // Even if CSRF token is stale on logout, do not crash; redirect safely.
}

header('Location: /login.php');
exit;
