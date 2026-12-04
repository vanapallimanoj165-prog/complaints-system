<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\DevAuthService;
use App\Auth\SessionManager;
use App\Config\Database;
use Throwable;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login.php');
    exit;
}

$email = (string) ($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');

try {
    $devAuth = new DevAuthService(Database::getConnection());
    $user = $devAuth->authenticate($email, $password);

    SessionManager::login($user);
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
} catch (Throwable $e) {
    header('Location: /login.php?error=' . urlencode($e->getMessage()));
    exit;
}
