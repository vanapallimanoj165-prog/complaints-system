<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['coordinator']);

$allowedStatuses = ['SUBMITTED', 'IN_PROGRESS', 'ESCALATED', 'RETURNED', 'RESOLVED'];
$allowedPriorities = ['URGENT', 'HIGH', 'MEDIUM', 'LOW'];
$statusFilter = isset($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true) ? $_GET['status'] : '';
$priorityFilter = isset($_GET['priority']) && in_array($_GET['priority'], $allowedPriorities, true) ? $_GET['priority'] : '';
$search = trim((string) ($_GET['q'] ?? ''));

try {
    $service = new ComplaintService(Database::getConnection());
    $allComplaints = $service->getCoordinatorComplaints((int) $user['id']);
} catch (Throwable $e) {
    error_log('Coordinator complaints error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Complaints', 'We could not load department complaints right now. Please try again.', $user);
}

$filtered = array_values(array_filter($allComplaints, static function (array $c) use ($statusFilter, $priorityFilter, $search): bool {
    if ($statusFilter !== '' && $c['status'] !== $statusFilter) {
        return false;
    }
    if ($priorityFilter !== '' && ($c['priority'] ?? 'MEDIUM') !== $priorityFilter) {
        return false;
    }
    if ($search !== '') {
        $needle = mb_strtolower($search);
        $haystack = mb_strtolower($c['token'] . ' ' . $c['title'] . ' ' . $c['student_name'] . ' ' . ($c['student_roll_number'] ?? '') . ' ' . $c['department_name']);
        if (!str_contains($haystack, $needle)) {
            return false;
        }
    }
    return true;
}));

$perPage = 15;
$totalItems = count($filtered);
$totalPages = max(1, (int) ceil($totalItems / $perPage));
$page = max(1, min($totalPages, (int) ($_GET['page'] ?? 1)));
$complaints = array_slice($filtered, ($page - 1) * $perPage, $perPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Complaints - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'complaints'); ?>
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0">Department Complaints</h1>
        <form method="GET" action="/coordinator/complaints.php" class="d-flex flex-wrap gap-2">
            <select name="status" class="form-select form-select-sm" style="width: auto;">
                <option value="">All Statuses</option>
                <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <select name="priority" class="form-select form-select-sm" style="width: auto;">
                <option value="">All Priorities</option>
                <?php foreach ($allowedPriorities as $pr): ?>
                    <option value="<?= $pr ?>" <?= $priorityFilter === $pr ? 'selected' : '' ?>><?= $pr ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="q" value="<?= Layout::e($search) ?>" class="form-control form-control-sm" placeholder="Search token, title, student..." style="width: 220px;">
            <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
            <?php if ($statusFilter !== '' || $priorityFilter !== '' || $search !== ''): ?>
                <a href="/coordinator/complaints.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($allComplaints)): ?>
        <div class="alert alert-info">No complaints assigned to your department yet.</div>
    <?php elseif (empty($complaints)): ?>
        <div class="alert alert-info">No complaints match your current filter. <a href="/coordinator/complaints.php" class="alert-link">Clear filters</a>.</div>
    <?php else: ?>
        <div class="table-responsive bg-white shadow-sm rounded">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Token</th>
                        <th>Title</th>
                        <th>Student</th>
                        <th>Department</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $c): ?>
                        <tr>
                            <td><code><?= Layout::e($c['token']) ?></code></td>
                            <td><?= Layout::e($c['title']) ?></td>
                            <td><?= Layout::e($c['student_name']) ?><?= !empty($c['student_roll_number']) ? ' (' . Layout::e($c['student_roll_number']) . ')' : '' ?></td>
                            <td><?= Layout::e($c['department_name']) ?></td>
                            <td><?= Layout::priorityBadge((string) ($c['priority'] ?? 'MEDIUM')) ?></td>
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
        <?php Layout::renderPagination($page, $totalPages, ['status' => $statusFilter, 'priority' => $priorityFilter, 'q' => $search]); ?>
    <?php endif; ?>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
