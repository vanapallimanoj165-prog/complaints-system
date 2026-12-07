<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['coordinator']);

try {
    $service = new ComplaintService(Database::getConnection());
    $complaints = $service->getCoordinatorComplaints((int) $user['id']);
} catch (Throwable $e) {
    error_log('Coordinator dashboard error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Dashboard', 'We could not load your dashboard right now. Please try again.', $user);
}

$total = count($complaints);
$pending = count(array_filter($complaints, static fn (array $c): bool => in_array($c['status'], ['SUBMITTED', 'IN_PROGRESS', 'RETURNED'], true)));
$resolved = count(array_filter($complaints, static fn (array $c): bool => $c['status'] === 'RESOLVED'));
$escalated = count(array_filter($complaints, static fn (array $c): bool => $c['status'] === 'ESCALATED'));
$recent = array_slice($complaints, 0, 5);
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
<?php Layout::renderNav($user, 'dashboard'); ?>
<div class="container py-4">
    <h1 class="h4 mb-4">Welcome, <?= Layout::e($user['name']) ?></h1>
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
    <div class="mb-4">
        <a href="/coordinator/complaints.php" class="btn btn-primary">View Department Complaints</a>
    </div>

    <?php if (!empty($recent)): ?>
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Recent Assigned Complaints</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Token</th>
                            <th>Title</th>
                            <th>Student</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $c): ?>
                            <tr>
                                <td><code><?= Layout::e($c['token']) ?></code></td>
                                <td><?= Layout::e($c['title']) ?></td>
                                <td><?= Layout::e($c['student_name']) ?><?= !empty($c['student_roll_number']) ? ' (' . Layout::e($c['student_roll_number']) . ')' : '' ?></td>
                                <td><?= Layout::statusBadge($c['status']) ?></td>
                                <td class="small text-muted"><?= Layout::e($c['created_at']) ?></td>
                                <td class="text-end">
                                    <a href="/coordinator/complaint-details.php?id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-primary">Review</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
