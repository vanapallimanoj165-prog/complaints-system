<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Feedback\FeedbackService;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['student']);
$complaintId = (int) ($_GET['id'] ?? 0);

try {
    $pdo = Database::getConnection();
    $service = new ComplaintService($pdo);
    $feedbackService = new FeedbackService($pdo);
    $complaint = $service->getStudentComplaintById($complaintId, (int) $user['id']);
} catch (Throwable $e) {
    error_log('Student complaint-details load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Complaint', 'We could not load this complaint right now. Please try again.', $user);
}

if ($complaint === null) {
    Layout::renderErrorPage(404, 'Complaint Not Found', 'The requested complaint does not exist or you do not have access to it.', $user);
}

$feedbackError = null;
$feedbackSuccess = null;
$rating = '';
$comment = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_feedback') {
    $rating = (string) ($_POST['rating'] ?? '');
    $comment = (string) ($_POST['comment'] ?? '');

    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        $feedbackService->submitFeedback(
            $complaintId,
            (int) $user['id'],
            (int) $rating,
            $comment
        );
        $feedbackSuccess = 'Thank you for your feedback!';
    } catch (Throwable $e) {
        $feedbackError = Layout::safeErrorMessage($e, 'Unable to submit feedback. Please try again.');
    }
}

$feedback = $feedbackService->getFeedbackByComplaintId($complaintId);
$history = $service->getComplaintHistory($complaintId);
$createdFlash = SessionManager::getFlash('complaint_created');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complaint <?= Layout::e($complaint['token']) ?> - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'complaints'); ?>
<div class="container py-4">
    <div class="mb-3">
        <a href="/student/my-complaints.php" class="btn btn-sm btn-outline-secondary">&larr; Back to My Complaints</a>
    </div>

    <?php if ($createdFlash): ?>
        <div class="alert alert-success">
            <?= Layout::e($createdFlash) ?>
        </div>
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
                Department: <strong><?= Layout::e($complaint['department_name']) ?></strong> |
                Assigned to: <strong><?= Layout::e($complaint['assigned_to_name'] ?? 'Unassigned') ?></strong>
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

    <?php if ($complaint['status'] === 'RESOLVED'): ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Feedback</h2>
                <?php if ($feedbackError): ?>
                    <div class="alert alert-danger"><?= Layout::e($feedbackError) ?></div>
                <?php endif; ?>
                <?php if ($feedbackSuccess): ?>
                    <div class="alert alert-success"><?= Layout::e($feedbackSuccess) ?></div>
                <?php endif; ?>

                <?php if ($feedback !== null): ?>
                    <p class="mb-1"><strong>Rating:</strong> <?= (int) $feedback['rating'] ?> / 5</p>
                    <?php if (!empty($feedback['comment'])): ?>
                        <p class="mb-0"><strong>Comment:</strong> <?= nl2br(Layout::e($feedback['comment'])) ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <form method="POST" action="/student/complaint-details.php?id=<?= (int) $complaint['id'] ?>">
                        <?= SessionManager::csrfField() ?>
                        <input type="hidden" name="action" value="submit_feedback">
                        <div class="mb-3">
                            <label for="rating" class="form-label">Rating (1 to 5)</label>
                            <select class="form-select" id="rating" name="rating" required>
                                <option value="">Select rating...</option>
                                <?php for ($r = 5; $r >= 1; $r--): ?>
                                    <option value="<?= $r ?>" <?= (string) $r === $rating ? 'selected' : '' ?>><?= $r ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="comment" class="form-label">Comment (optional)</label>
                            <textarea class="form-control" id="comment" name="comment" rows="3"><?= Layout::e($comment) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Submit Feedback</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
