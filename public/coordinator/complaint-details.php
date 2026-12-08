<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Uploads\ImageUploadService;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['coordinator']);
$complaintId = (int) ($_GET['id'] ?? 0);

try {
    $service = new ComplaintService(Database::getConnection());
    $complaint = $service->getCoordinatorComplaintById($complaintId, (int) $user['id']);
} catch (Throwable $e) {
    error_log('Coordinator complaint-details load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Complaint', 'We could not load this complaint right now. Please try again.', $user);
}

if ($complaint === null) {
    Layout::renderErrorPage(404, 'Complaint Not Found', 'The requested complaint does not exist or is not assigned to you.', $user);
}

$error = null;
$success = null;
$remarks = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $remarks = (string) ($_POST['remarks'] ?? '');

    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'in_progress') {
            $service->markInProgressByCoordinator($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint marked as In Progress.';
            $remarks = '';
        } elseif ($action === 'resolve') {
            $uploader = new ImageUploadService();
            $resolutionImage = $uploader->upload($_FILES['resolution_image'] ?? null, 'resolved');
            $service->resolveByCoordinator($complaintId, (int) $user['id'], $remarks, $resolutionImage);
            $success = 'Complaint resolved.';
            $remarks = '';
        } elseif ($action === 'escalate') {
            $service->escalateByCoordinator($complaintId, (int) $user['id'], $remarks);
            $success = 'Complaint escalated to College Management.';
            $remarks = '';
        } elseif ($action === 'update_priority') {
            $service->updatePriority($complaintId, (int) $user['id'], (string) ($_POST['priority'] ?? 'MEDIUM'), $remarks);
            $success = 'Complaint priority updated.';
            $remarks = '';
        } else {
            throw new RuntimeException('Invalid action.');
        }
        $complaint = $service->getCoordinatorComplaintById($complaintId, (int) $user['id']) ?? $complaint;
    } catch (Throwable $e) {
        $error = Layout::safeErrorMessage($e, 'Unable to update complaint. Please try again.');
    }
}

$history = $service->getComplaintHistory($complaintId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review <?= Layout::e($complaint['token']) ?> - Coordinator Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'complaints'); ?>
<div class="container py-4">
    <div class="mb-3">
        <a href="/coordinator/complaints.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Department Complaints</a>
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
                <div class="d-flex gap-2">
                    <?= Layout::priorityBadge((string) ($complaint['priority'] ?? 'MEDIUM')) ?>
                    <?= Layout::statusBadge($complaint['status']) ?>
                </div>
            </div>
            <p class="text-muted small mb-3">
                Token: <code><?= Layout::e($complaint['token']) ?></code> |
                Student: <strong><?= Layout::e($complaint['student_name']) ?></strong><?= !empty($complaint['student_roll_number']) ? ' (' . Layout::e($complaint['student_roll_number']) . ')' : '' ?> |
                Department: <strong><?= Layout::e($complaint['department_name']) ?></strong>
                <?php if (!empty($complaint['location_summary'])): ?>
                    <br>Location: <strong><?= Layout::e($complaint['location_summary']) ?></strong>
                <?php endif; ?>
            </p>
            <p class="mb-0"><?= nl2br(Layout::e($complaint['description'])) ?></p>
            <?php if (!empty($complaint['complaint_image']) || !empty($complaint['resolution_image'])): ?>
                <div class="row g-3 mt-3">
                    <?php if (!empty($complaint['complaint_image'])): ?>
                        <div class="col-md-6">
                            <div class="small text-muted mb-1 fw-semibold">Complaint Photo (Before)</div>
                            <a href="<?= Layout::e($complaint['complaint_image']) ?>" target="_blank" rel="noopener">
                                <img src="<?= Layout::e($complaint['complaint_image']) ?>" alt="Complaint photo" class="img-fluid rounded border" style="max-height: 280px;">
                            </a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($complaint['resolution_image'])): ?>
                        <div class="col-md-6">
                            <div class="small text-muted mb-1 fw-semibold">Resolution Proof (After)</div>
                            <a href="<?= Layout::e($complaint['resolution_image']) ?>" target="_blank" rel="noopener">
                                <img src="<?= Layout::e($complaint['resolution_image']) ?>" alt="Resolution proof" class="img-fluid rounded border" style="max-height: 280px;">
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!in_array($complaint['status'], ['RESOLVED', 'ESCALATED'], true)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Coordinator Actions</h2>
                <form method="POST" action="/coordinator/complaint-details.php?id=<?= (int) $complaint['id'] ?>" id="coordActionForm" enctype="multipart/form-data">
                    <?= SessionManager::csrfField() ?>
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Remarks / Resolution / Escalation Reason</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="3" placeholder="Optional for In Progress; required for Resolve and Escalate"><?= Layout::e($remarks) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="resolution_image" class="form-label">Resolution Proof Photo (optional when resolving, JPG/PNG/WEBP, max 5 MB)</label>
                        <input type="file" class="form-control" id="resolution_image" name="resolution_image" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if ($complaint['status'] !== 'IN_PROGRESS'): ?>
                            <button type="submit" name="action" value="in_progress" class="btn btn-warning">Mark In Progress</button>
                        <?php endif; ?>
                        <button type="submit" name="action" value="resolve" class="btn btn-success" data-require-remarks="1" data-confirm="Mark this complaint as resolved?">Resolve Complaint</button>
                        <button type="submit" name="action" value="escalate" class="btn btn-danger" data-require-remarks="1" data-confirm="Escalate this complaint to College Management?">Escalate to Management</button>
                    </div>
                </form>
                <hr class="my-3">
                <form method="POST" action="/coordinator/complaint-details.php?id=<?= (int) $complaint['id'] ?>" class="row g-2 align-items-end">
                    <?= SessionManager::csrfField() ?>
                    <input type="hidden" name="action" value="update_priority">
                    <div class="col-md-4">
                        <label for="coord_priority" class="form-label small mb-1">Adjust Priority</label>
                        <select id="coord_priority" name="priority" class="form-select form-select-sm">
                            <?php foreach (ComplaintService::PRIORITIES as $pr): ?>
                                <option value="<?= $pr ?>" <?= ($complaint['priority'] ?? 'MEDIUM') === $pr ? 'selected' : '' ?>><?= $pr ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="coord_priority_remarks" class="form-label small mb-1">Reason (optional)</label>
                        <input type="text" id="coord_priority_remarks" name="remarks" class="form-control form-control-sm" placeholder="Reason for priority change">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-sm btn-outline-primary w-100">Update Priority</button>
                    </div>
                </form>
            </div>
        </div>
        <script>
        document.getElementById('coordActionForm')?.addEventListener('submit', function (e) {
            const btn = e.submitter;
            const remarks = document.getElementById('remarks');
            if (btn && btn.dataset.requireRemarks === '1' && remarks.value.trim() === '') {
                e.preventDefault();
                remarks.focus();
                alert('Please enter remarks or a reason before proceeding.');
                return;
            }
            if (btn && btn.dataset.confirm && !confirm(btn.dataset.confirm)) {
                e.preventDefault();
            }
        });
        </script>
    <?php endif; ?>

    <h2 class="h5 mb-3">History</h2>
    <ul class="list-group shadow-sm">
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
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
