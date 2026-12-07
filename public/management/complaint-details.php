<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Feedback\FeedbackService;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['management']);
$complaintId = (int) ($_GET['id'] ?? 0);

try {
    $pdo = Database::getConnection();
    $service = new ComplaintService($pdo);
    $feedbackService = new FeedbackService($pdo);
    $complaint = $service->getComplaintById($complaintId);
} catch (Throwable $e) {
    error_log('Management complaint-details load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Complaint', 'We could not load this complaint right now. Please try again.', $user);
}

if ($complaint === null) {
    Layout::renderErrorPage(404, 'Complaint Not Found', 'The requested complaint does not exist.', $user);
}

$error = null;
$success = null;
$remarks = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $remarks = (string) ($_POST['remarks'] ?? '');

    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'resolve') {
            $service->resolveByManagement($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint resolved.';
            $remarks = '';
        } elseif ($action === 'return') {
            $service->returnToCoordinatorByManagement($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint returned to department coordinator.';
            $remarks = '';
        } else {
            throw new RuntimeException('Invalid action.');
        }
        $complaint = $service->getComplaintById($complaintId) ?? $complaint;
    } catch (Throwable $e) {
        $error = Layout::safeErrorMessage($e, 'Unable to update complaint. Please try again.');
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
    <title>Review <?= Layout::e($complaint['token']) ?> - College Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'complaints'); ?>
<div class="container py-4">
    <div class="mb-3">
        <a href="/management/complaints.php" class="btn btn-sm btn-outline-secondary">&larr; Back to All Complaints</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= Layout::e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= Layout::e($success) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <h1 class="h4 mb-0"><?= Layout::e($complaint['title']) ?></h1>
                <?= Layout::statusBadge($complaint['status']) ?>
            </div>
            <p class="text-muted small mb-3">
                Token: <code><?= Layout::e($complaint['token']) ?></code> |
                Student: <strong><?= Layout::e($complaint['student_name']) ?></strong><?= !empty($complaint['student_roll_number']) ? ' (' . Layout::e($complaint['student_roll_number']) . ')' : '' ?> |
                Department: <strong><?= Layout::e($complaint['department_name']) ?></strong> |
                Assigned to: <strong><?= Layout::e($complaint['assigned_to_name'] ?? 'Unassigned') ?></strong>
            </p>
            <p class="mb-0"><?= nl2br(Layout::e($complaint['description'])) ?></p>
        </div>
    </div>

    <?php if ($complaint['status'] !== 'RESOLVED'): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Management Actions</h2>
                <form method="POST" action="/management/complaint-details.php?id=<?= (int) $complaint['id'] ?>" id="mgmtActionForm">
                    <?= SessionManager::csrfField() ?>
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Resolution Remarks / Return Reason</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="3" required placeholder="Required for Resolve or Return"><?= Layout::e($remarks) ?></textarea>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" name="action" value="resolve" class="btn btn-success" data-confirm="Mark this complaint as resolved?">Resolve Complaint</button>
                        <?php if ($complaint['status'] === 'ESCALATED'): ?>
                            <button type="submit" name="action" value="return" class="btn btn-warning" data-confirm="Return this complaint to the department coordinator?">Return to Coordinator</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
        <script>
        document.getElementById('mgmtActionForm')?.addEventListener('submit', function (e) {
            const btn = e.submitter;
            if (btn && btn.dataset.confirm && !confirm(btn.dataset.confirm)) {
                e.preventDefault();
            }
        });
        </script>
    <?php endif; ?>

    <h2 class="h5 mb-3">History</h2>
    <ul class="list-group shadow-sm mb-4">
        <?php foreach ($history as $item): ?>
            <li class="list-group-item">
                <div class="d-flex justify-content-between align-items-center">
                    <div><?= Layout::statusBadge($item['to_status']) ?></div>
                    <span class="small text-muted"><?= Layout::e($item['created_at']) ?></span>
                </div>
                <div class="small text-muted mt-1">By <?= Layout::e($item['changed_by_name']) ?> (<?= Layout::e($item['changed_by_role']) ?>)</div>
                <?php if (!empty($item['remarks'])): ?>
                    <div class="mt-1"><?= nl2br(Layout::e($item['remarks'])) ?></div>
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
                    <p class="mb-0"><strong>Comment:</strong> <?= nl2br(Layout::e($feedback['comment'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
