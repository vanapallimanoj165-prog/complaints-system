<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Complaints\ComplaintService;
use App\Config\Database;

$user = AuthMiddleware::requireRole(['coordinator']);
$service = new ComplaintService(Database::getConnection());
$complaints = $service->getCoordinatorComplaints((int) $user['id']);

$total = count($complaints);
$pending = count(array_filter($complaints, static fn (array $c): bool => in_array($c['status'], ['SUBMITTED', 'IN_PROGRESS', 'RETURNED'], true)));
$resolved = count(array_filter($complaints, static fn (array $c): bool => $c['status'] === 'RESOLVED'));
$escalated = count(array_filter($complaints, static fn (array $c): bool => $c['status'] === 'ESCALATED'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coordinator Dashboard - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/coordinator/dashboard.php">Coordinator Portal</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/coordinator/complaints.php" class="btn btn-primary btn-sm">Department Complaints</a>
            <span class="small"><?= htmlspecialchars($user['name']) ?></span>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <h1 class="h4 mb-4">Welcome, <?= htmlspecialchars($user['name']) ?></h1>
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Total Assigned</div>
                <div class="fs-3 fw-bold"><?= $total ?></div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Action Needed</div>
                <div class="fs-3 fw-bold text-warning"><?= $pending ?></div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Escalated</div>
                <div class="fs-3 fw-bold text-danger"><?= $escalated ?></div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm"><div class="card-body">
                <div class="text-muted small">Resolved</div>
                <div class="fs-3 fw-bold text-success"><?= $resolved ?></div>
            </div></div>
        </div>
    </div>
    <a href="/coordinator/complaints.php" class="btn btn-primary">View Department Complaints</a>
</div>
</body>
</html>
