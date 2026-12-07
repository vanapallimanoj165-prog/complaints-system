<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Uploads\ImageUploadService;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['student']);

try {
    $service = new ComplaintService(Database::getConnection());
    $departments = $service->getActiveDepartments();
} catch (Throwable $e) {
    error_log('Student raise-complaint load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Form', 'We could not load the complaint form right now. Please try again.', $user);
}

$error = null;
$departmentId = '';
$title = '';
$description = '';
$impactScope = 'INDIVIDUAL';
$urgency = 'NORMAL';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $departmentId = (string) ($_POST['department_id'] ?? '');
    $title = (string) ($_POST['title'] ?? '');
    $description = (string) ($_POST['description'] ?? '');
    $impactScope = (string) ($_POST['impact_scope'] ?? 'INDIVIDUAL');
    $urgency = (string) ($_POST['urgency'] ?? 'NORMAL');

    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        $uploader = new ImageUploadService();
        $complaintImage = $uploader->upload($_FILES['complaint_image'] ?? null, 'complaint');
        $complaint = $service->submitComplaint(
            (int) $user['id'],
            (int) $departmentId,
            $title,
            $description,
            $impactScope,
            $urgency,
            $complaintImage
        );
        SessionManager::setFlash('complaint_created', 'Complaint submitted! Your tracking token is ' . $complaint['token'] . '.');
        header('Location: /student/complaint-details.php?id=' . (int) $complaint['id']);
        exit;
    } catch (Throwable $e) {
        $error = Layout::safeErrorMessage($e, 'Unable to submit your complaint. Please check your inputs and try again.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raise Complaint - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'raise'); ?>
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Raise a Complaint</h1>

                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= Layout::e($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($departments)): ?>
                        <div class="alert alert-warning mb-0">
                            No active departments are available to receive complaints right now. Please contact IT Admin.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="/student/raise-complaint.php" enctype="multipart/form-data">
                            <?= SessionManager::csrfField() ?>
                            <div class="mb-3">
                                <label for="department_id" class="form-label">Department</label>
                                <select class="form-select" id="department_id" name="department_id" required>
                                    <option value="">Select a department...</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?= (int) $dept['id'] ?>" <?= (string) $dept['id'] === $departmentId ? 'selected' : '' ?>>
                                            <?= Layout::e($dept['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="title" class="form-label">Title</label>
                                <input type="text"
                                       class="form-control"
                                       id="title"
                                       name="title"
                                       maxlength="255"
                                       value="<?= Layout::e($title) ?>"
                                       required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="impact_scope" class="form-label">Who is affected?</label>
                                    <select class="form-select" id="impact_scope" name="impact_scope">
                                        <option value="INDIVIDUAL" <?= $impactScope === 'INDIVIDUAL' ? 'selected' : '' ?>>Just me / my room</option>
                                        <option value="FLOOR_OR_CLASS" <?= $impactScope === 'FLOOR_OR_CLASS' ? 'selected' : '' ?>>Whole floor or classroom</option>
                                        <option value="WHOLE_BLOCK" <?= $impactScope === 'WHOLE_BLOCK' ? 'selected' : '' ?>>Whole hostel block / campus</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="urgency" class="form-label">How urgent is it?</label>
                                    <select class="form-select" id="urgency" name="urgency">
                                        <option value="NORMAL" <?= $urgency === 'NORMAL' ? 'selected' : '' ?>>Normal</option>
                                        <option value="SOON" <?= $urgency === 'SOON' ? 'selected' : '' ?>>Needs quick attention</option>
                                        <option value="EMERGENCY" <?= $urgency === 'EMERGENCY' ? 'selected' : '' ?>>Emergency / Safety risk</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control"
                                          id="description"
                                          name="description"
                                          rows="5"
                                          required><?= Layout::e($description) ?></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="complaint_image" class="form-label">Photo (optional, JPG/PNG/WEBP, max 5 MB)</label>
                                <input type="file"
                                       class="form-control"
                                       id="complaint_image"
                                       name="complaint_image"
                                       accept="image/jpeg,image/png,image/webp">
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">Submit Complaint</button>
                                <a href="/student/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
