<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Feedback\FeedbackService;
use Throwable;

$user = AuthMiddleware::requireRole(['student']);
$complaintId = (int) ($_GET['id'] ?? 0);

$pdo = Database::getConnection();
$service = new ComplaintService($pdo);
$feedbackService = new FeedbackService($pdo);
$complaint = $service->getStudentComplaintById($complaintId, (int) $user['id']);

if ($complaint === null) {
    http_response_code(404);
    echo 'Complaint not found.';
    exit;
}

$feedbackError = null;
$feedbackSuccess = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_feedback') {
    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        $feedbackService->submitFeedback(
            $complaintId,
            (int) $user['id'],
            (int) ($_POST['rating'] ?? 0),
            (string) ($_POST['comment'] ?? '')
        );
        $feedbackSuccess = 'Thank you for your feedback!';
    } catch (Throwable $e) {
        $feedbackError = $e->getMessage();
    }
}

$feedback = $feedbackService->getFeedbackByComplaintId($complaintId);
$history = $service->getComplaintHistory($complaintId);
$created = isset($_GET['created']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complaint <?= htmlspecialchars($complaint['token']) ?> - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/student/dashboard.php">Student Portal</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/student/my-complaints.php" class="btn btn-outline-light btn-sm">My Complaints</a>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <?php if ($created): ?>
        <div class="alert alert-success">
            Complaint submitted! Your tracking token is <strong><?= htmlspecialchars($complaint['token']) ?></strong>.
        </div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <h1 class="h4 mb-0"><?= htmlspecialchars($complaint['title']) ?></h1>
                <span class="badge bg-secondary"><?= htmlspecialchars($complaint['status']) ?></span>
            </div>
            <p class="text-muted small mb-3">
                Token: <code><?= htmlspecialchars($complaint['token']) ?></code> |
                Department: <strong><?= htmlspecialchars($complaint['department_name']) ?></strong> |
                Assigned to: <strong><?= htmlspecialchars($complaint['assigned_to_name'] ?? 'Unassigned') ?></strong>
            </p>
            <p class="mb-0"><?= nl2br(htmlspecialchars($complaint['description'])) ?></p>
        </div>
    </div>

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

    <?php if ($complaint['status'] === 'RESOLVED'): ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Feedback</h2>
                <?php if ($feedbackError): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($feedbackError) ?></div>
                <?php endif; ?>
                <?php if ($feedbackSuccess): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($feedbackSuccess) ?></div>
                <?php endif; ?>

                <?php if ($feedback !== null): ?>
                    <p class="mb-1"><strong>Rating:</strong> <?= (int) $feedback['rating'] ?> / 5</p>
                    <?php if (!empty($feedback['comment'])): ?>
                        <p class="mb-0"><strong>Comment:</strong> <?= nl2br(htmlspecialchars($feedback['comment'])) ?></p>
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
                                    <option value="<?= $r ?>"><?= $r ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="comment" class="form-label">Comment (optional)</label>
                            <textarea class="form-control" id="comment" name="comment" rows="3"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Submit Feedback</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
