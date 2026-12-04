<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;

header('Content-Type: application/json; charset=utf-8');

try {
    Database::getConnection()->query('SELECT 1');
    http_response_code(200);
    echo json_encode(['status' => 'ok']);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['status' => 'error']);
}
