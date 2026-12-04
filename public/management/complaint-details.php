<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Feedback\FeedbackService;
use Throwable;

$user = AuthMiddleware::requireRole(['management']);
$complaintId = (int) ($_GET['id'] ?? 0);

$pdo = Database::getConnection();
$service = new ComplaintService($pdo);
$feedbackService = new FeedbackService($pdo);
$complaint = $service->getComplaintById($complaintId);

if ($complaint === null) {
    http_response_code(404);
    echo 'Complaint not found.';
    exit;
}

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $remarks = (string) ($_POST['remarks'] ?? '');

    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'resolve') {
            $service->resolveByManagement($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint resolved.';
        } elseif ($action === 'return') {
            $service->returnToCoordinatorByManagement($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint returned to department coordinator.';
        }
        $complaint = $service->getComplaintById($complaintId);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$history = $service->getComplaintHistory($complaintId);
$feedback = $feedbackService->getFeedbackByComplaintId($complaintId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review <?= htmlspecialchars($complaint['token']) ?> - College Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/management/dashboard.php">College Management</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/management/complaints.php" class="btn btn-outline-light btn-sm">All Complaints</a>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <h1 class="h4 mb-0"><?= htmlspecialchars($complaint['title']) ?></h1>
                <span class="badge bg-secondary"><?= htmlspecialchars($complaint['status']) ?></span>
            </div>
            <p class="text-muted small mb-3">
                Token: <code><?= htmlspecialchars($complaint['token']) ?></code> |
                Student: <strong><?= htmlspecialchars($complaint['student_name']) ?></strong> (<?= htmlspecialchars((string) $complaint['student_roll_number']) ?>) |
                Department: <strong><?= htmlspecialchars($complaint['department_name']) ?></strong> |
                Assigned to: <strong><?= htmlspecialchars($complaint['assigned_to_name'] ?? 'Unassigned') ?></strong>
            </p>
            <p class="mb-0"><?= nl2br(htmlspecialchars($complaint['description'])) ?></p>
        </div>
    </div>

    <?php if ($complaint['status'] !== 'RESOLVED'): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Management Actions</h2>
                <form method="POST" action="/management/complaint-details.php?id=<?= (int) $complaint['id'] ?>">
                    <?= SessionManager::csrfField() ?>
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Resolution Remarks / Return Reason</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="3" required placeholder="Required for Resolve or Return"></textarea>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" name="action" value="resolve" class="btn btn-success">Resolve Complaint</button>
                        <button type="submit" name="action" value="return" class="btn btn-warning">Return to Coordinator</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <h2 class="h5 mb-3">History</h2>
    <ul class="list-group shadow-sm mb-4">
        <?php foreach ($history as $item): ?>
            <li class="list-group-item">
                <div class="d-flex justify-content-between">
                    <strong><?= htmlspecialchars($item['to_status']) ?></strong>
                    <span class="small text-muted"><?= htmlspecialchars($item['created_at']) ?></span>
                </div>
                <div class="small text-muted">By <?= htmlspecialchars($item['changed_by_name']) ?> (<?= htmlspecialchars($item['changed_by_role']) ?>)</div>
                <?php if (!empty($item['remarks'])): ?>
                    <div class="mt-1"><?= nl2br(htmlspecialchars($item['remarks'])) ?></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($feedback !== null): ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-2">Student Feedback</h2>
                <p class="mb-1"><strong>Rating:</strong> <?= (int) $feedback['rating'] ?> / 5</p>
                <?php if (!empty($feedback['comment'])): ?>
                    <p class="mb-0"><strong>Comment:</strong> <?= nl2br(htmlspecialchars($feedback['comment'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
