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
$locationType = 'HOSTEL';
$campus = '';
$hostelName = '';
$academicBlock = '';
$floorNumber = '';
$roomNumber = '';
$classroom = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $departmentId = (string) ($_POST['department_id'] ?? '');
    $title = (string) ($_POST['title'] ?? '');
    $description = (string) ($_POST['description'] ?? '');
    $impactScope = (string) ($_POST['impact_scope'] ?? 'INDIVIDUAL');
    $urgency = (string) ($_POST['urgency'] ?? 'NORMAL');
    $locationType = (string) ($_POST['location_type'] ?? 'HOSTEL');
    $campus = (string) ($_POST['campus'] ?? '');
    $hostelName = (string) ($_POST['hostel_name'] ?? '');
    $academicBlock = (string) ($_POST['academic_block'] ?? '');
    $floorNumber = (string) ($_POST['floor_number'] ?? '');
    $roomNumber = (string) ($_POST['room_number'] ?? '');
    $classroom = (string) ($_POST['classroom'] ?? '');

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
            $complaintImage,
            $locationType,
            [
                'campus' => $campus,
                'hostel_name' => $hostelName,
                'academic_block' => $academicBlock,
                'floor_number' => $floorNumber,
                'room_number' => $roomNumber,
                'classroom' => $classroom,
            ]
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
                            <div class="mb-3 p-3 bg-light border rounded">
                                <label class="form-label fw-semibold">Location</label>
                                <div class="mb-3">
                                    <select class="form-select" id="location_type" name="location_type" required>
                                        <option value="HOSTEL" <?= $locationType === 'HOSTEL' ? 'selected' : '' ?>>Hostel Block</option>
                                        <option value="ACADEMIC" <?= $locationType === 'ACADEMIC' ? 'selected' : '' ?>>Academic Block</option>
                                    </select>
                                </div>

                                <div id="hostelFields" class="row g-2">
                                    <div class="col-md-6">
                                        <label for="campus" class="form-label small mb-1">Campus</label>
                                        <select class="form-select form-select-sm" id="campus" name="campus">
                                            <option value="">Select campus...</option>
                                            <?php foreach (ComplaintService::HOSTEL_CAMPUSES as $cName): ?>
                                                <option value="<?= Layout::e($cName) ?>" <?= $campus === $cName ? 'selected' : '' ?>><?= Layout::e($cName) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="hostel_name" class="form-label small mb-1">Hostel Name</label>
                                        <input type="text" class="form-control form-control-sm" id="hostel_name" name="hostel_name" placeholder="e.g., Hostel B2" value="<?= Layout::e($hostelName) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="hostel_floor" class="form-label small mb-1">Floor Number</label>
                                        <input type="text" class="form-control form-control-sm" id="hostel_floor" name="floor_number" placeholder="e.g., Ground Floor / 2nd Floor" value="<?= Layout::e($floorNumber) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="room_number" class="form-label small mb-1">Room Number (optional)</label>
                                        <input type="text" class="form-control form-control-sm" id="room_number" name="room_number" placeholder="e.g., 204" value="<?= Layout::e($roomNumber) ?>">
                                    </div>
                                </div>

                                <div id="academicFields" class="row g-2 d-none">
                                    <div class="col-md-4">
                                        <label for="academic_block" class="form-label small mb-1">Academic Block Name</label>
                                        <input type="text" class="form-control form-control-sm" id="academic_block" name="academic_block" placeholder="e.g., Academic Block 1 / AB-2" value="<?= Layout::e($academicBlock) ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="academic_floor" class="form-label small mb-1">Floor Number</label>
                                        <input type="text" class="form-control form-control-sm" id="academic_floor" name="floor_number" placeholder="e.g., 1st Floor / Floor 2" value="<?= Layout::e($floorNumber) ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="classroom" class="form-label small mb-1">Classroom Name / No.</label>
                                        <input type="text" class="form-control form-control-sm" id="classroom" name="classroom" placeholder="e.g., CR-105 / Lab 2" value="<?= Layout::e($classroom) ?>">
                                    </div>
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
<script>
(function () {
    const typeSelect = document.getElementById('location_type');
    const hostelBox = document.getElementById('hostelFields');
    const academicBox = document.getElementById('academicFields');
    if (!typeSelect || !hostelBox || !academicBox) return;

    function syncLocationFields() {
        const isHostel = typeSelect.value === 'HOSTEL';
        hostelBox.classList.toggle('d-none', !isHostel);
        academicBox.classList.toggle('d-none', isHostel);

        hostelBox.querySelectorAll('input, select').forEach(el => {
            el.disabled = !isHostel;
        });
        academicBox.querySelectorAll('input, select').forEach(el => {
            el.disabled = isHostel;
        });

        document.getElementById('campus').required = isHostel;
        document.getElementById('hostel_name').required = isHostel;
        document.getElementById('hostel_floor').required = isHostel;

        document.getElementById('academic_block').required = !isHostel;
        document.getElementById('academic_floor').required = !isHostel;
        document.getElementById('classroom').required = !isHostel;
    }

    typeSelect.addEventListener('change', syncLocationFields);
    syncLocationFields();
})();
</script>
</body>
</html>
