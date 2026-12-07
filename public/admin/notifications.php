<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Admin\AdminService;
use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Config\Database;
use App\Notifications\NotificationService;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['admin']);
$pdo = Database::getConnection();
$adminService = new AdminService($pdo);
$notificationService = new NotificationService($pdo);

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if (($_POST['action'] ?? '') === 'retry') {
            $sent = $notificationService->retry((int) ($_POST['notification_id'] ?? 0));
            if ($sent) {
                $success = 'Notification resent successfully.';
            } else {
                $error = 'Retry failed. Check SMTP settings and error message below.';
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$notifications = $adminService->getRecentNotifications(100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Notifications - IT Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'notifications'); ?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Email Notification Log</h1>
        <span class="text-muted small">Showing latest <?= count($notifications) ?> entries</span>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= Layout::e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= Layout::e($success) ?></div><?php endif; ?>

    <div class="table-responsive bg-white shadow-sm rounded">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Token</th>
                    <th>Recipient</th>
                    <th>Event</th>
                    <th>Subject</th>
                    <th>Status</th>
                    <th>Error / Sent At</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($notifications)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No notifications recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($notifications as $n): ?>
                        <tr>
                            <td><code><?= Layout::e($n['complaint_token']) ?></code></td>
                            <td><?= Layout::e($n['recipient_email']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= Layout::e($n['event_type']) ?></span></td>
                            <td><?= Layout::e($n['subject']) ?></td>
                            <td>
                                <?php if ($n['status'] === 'SENT'): ?>
                                    <span class="badge bg-success">Sent</span>
                                <?php elseif ($n['status'] === 'FAILED'): ?>
                                    <span class="badge bg-danger">Failed</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted">
                                <?= $n['status'] === 'SENT'
                                    ? Layout::e((string) ($n['sent_at'] ?? $n['created_at']))
                                    : Layout::e((string) ($n['error_message'] ?? $n['created_at'])) ?>
                            </td>
                            <td>
                                <?php if ($n['status'] !== 'SENT'): ?>
                                    <form method="POST" action="/admin/notifications.php" class="d-inline">
                                        <?= SessionManager::csrfField() ?>
                                        <input type="hidden" name="action" value="retry">
                                        <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Retry</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
