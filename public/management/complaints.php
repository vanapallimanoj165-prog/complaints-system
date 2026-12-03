<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Complaints\ComplaintService;
use App\Config\Database;

$user = AuthMiddleware::requireRole(['management']);
$statusFilter = isset($_GET['status']) ? (string) $_GET['status'] : null;

$service = new ComplaintService(Database::getConnection());
$complaints = $service->getAllComplaints($statusFilter);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Complaints - College Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/management/dashboard.php">College Management</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/management/dashboard.php" class="btn btn-outline-light btn-sm">Dashboard</a>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0"><?= $statusFilter === 'ESCALATED' ? 'Escalated Complaints' : 'All Complaints' ?></h1>
        <div class="btn-group btn-group-sm">
            <a href="/management/complaints.php" class="btn btn-outline-secondary <?= $statusFilter === null ? 'active' : '' ?>">All</a>
            <a href="/management/complaints.php?status=ESCALATED" class="btn btn-outline-danger <?= $statusFilter === 'ESCALATED' ? 'active' : '' ?>">Escalated</a>
            <a href="/management/complaints.php?status=RESOLVED" class="btn btn-outline-success <?= $statusFilter === 'RESOLVED' ? 'active' : '' ?>">Resolved</a>
        </div>
    </div>

    <?php if (empty($complaints)): ?>
        <div class="alert alert-info">No complaints found.</div>
    <?php else: ?>
        <div class="table-responsive bg-white shadow-sm rounded">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Token</th>
                        <th>Title</th>
                        <th>Student</th>
                        <th>Department</th>
                        <th>Assigned To</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $c): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($c['token']) ?></code></td>
                            <td><?= htmlspecialchars($c['title']) ?></td>
                            <td><?= htmlspecialchars($c['student_name']) ?> (<?= htmlspecialchars((string) $c['student_roll_number']) ?>)</td>
                            <td><?= htmlspecialchars($c['department_name']) ?></td>
                            <td><?= htmlspecialchars($c['assigned_to_name'] ?? 'Unassigned') ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($c['status']) ?></span></td>
                            <td>
                                <a href="/management/complaint-details.php?id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-primary">Review</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
