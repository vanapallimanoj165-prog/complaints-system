<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Auth\SessionManager;

SessionManager::logout();
header('Location: /login.php');
exit;
