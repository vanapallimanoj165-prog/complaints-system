<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Admin\AdminService;
use App\Auth\AuthMiddleware;
use App\Config\Database;

$user = AuthMiddleware::requireRole(['admin']);
$adminService = new AdminService(Database::getConnection());
$usersCount = count($adminService->getAllUsers());
$deptsCount = count($adminService->getAllDepartments());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Admin Dashboard - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/admin/dashboard.php">IT Admin Portal</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/admin/users.php" class="btn btn-primary btn-sm">Manage Users</a>
            <a href="/admin/departments.php" class="btn btn-outline-light btn-sm">Manage Departments</a>
            <span class="small"><?= htmlspecialchars($user['name']) ?></span>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <h1 class="h4 mb-4">Welcome, <?= htmlspecialchars($user['name']) ?></h1>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Total Users</div>
                <div class="fs-3 fw-bold"><?= $usersCount ?></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Departments</div>
                <div class="fs-3 fw-bold"><?= $deptsCount ?></div>
            </div></div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="/admin/users.php" class="btn btn-primary">Manage Users</a>
        <a href="/admin/departments.php" class="btn btn-outline-secondary">Manage Departments</a>
    </div>
</div>
</body>
</html>
