<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;

$user = SessionManager::user();
if ($user !== null) {
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
}

header('Location: /login.php');
exit;
