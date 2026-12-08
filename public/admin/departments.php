<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Admin\AdminService;
use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Config\Database;
use App\View\Layout;

$user = AuthMiddleware::requireRole(['admin']);

try {
    $adminService = new AdminService(Database::getConnection());
} catch (Throwable $e) {
    error_log('Admin departments init error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Departments', 'We could not load departments right now. Please try again.', $user);
}

$error = null;
$success = null;
$createWithCoordValues = ['name' => '', 'coordinator_name' => '', 'coordinator_email' => ''];
$createValues = ['name' => '', 'coordinator_id' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'create') {
            $createValues['name'] = (string) ($_POST['name'] ?? '');
            $createValues['coordinator_id'] = (string) ($_POST['coordinator_id'] ?? '');
            $coordId = $createValues['coordinator_id'] !== '' ? (int) $createValues['coordinator_id'] : null;
            $adminService->createDepartment($createValues['name'], $coordId);
            $success = 'Department created.';
            $createValues = ['name' => '', 'coordinator_id' => ''];
        } elseif ($action === 'create_with_coordinator') {
            $createWithCoordValues['name'] = (string) ($_POST['name'] ?? '');
            $createWithCoordValues['coordinator_name'] = (string) ($_POST['coordinator_name'] ?? '');
            $createWithCoordValues['coordinator_email'] = (string) ($_POST['coordinator_email'] ?? '');
            $adminService->createDepartmentWithCoordinator(
                $createWithCoordValues['name'],
                $createWithCoordValues['coordinator_email'],
                $createWithCoordValues['coordinator_name'],
                (string) ($_POST['coordinator_password'] ?? '')
            );
            $success = 'Department and coordinator account created.';
            $createWithCoordValues = ['name' => '', 'coordinator_name' => '', 'coordinator_email' => ''];
        } elseif ($action === 'update') {
            $coordId = isset($_POST['coordinator_id']) && $_POST['coordinator_id'] !== '' ? (int) $_POST['coordinator_id'] : null;
            $adminService->updateDepartment(
                (int) ($_POST['department_id'] ?? 0),
                (string) ($_POST['name'] ?? ''),
                $coordId,
                isset($_POST['is_active'])
            );
            $success = 'Department updated.';
        } else {
            throw new RuntimeException('Invalid action.');
        }
    } catch (Throwable $e) {
        $error = Layout::safeErrorMessage($e, 'Unable to save department. Please check your inputs.');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));

try {
    $allDepartments = $adminService->getAllDepartments();
    $coordinators = $adminService->getActiveCoordinators();
} catch (Throwable $e) {
    error_log('Admin departments load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Departments', 'We could not load departments right now. Please try again.', $user);
}

$filtered = array_values(array_filter($allDepartments, static function (array $d) use ($search): bool {
    if ($search === '') {
        return true;
    }
    $needle = mb_strtolower($search);
    return str_contains(mb_strtolower($d['name'] . ' ' . ($d['coordinator_name'] ?? '')), $needle);
}));

$perPage = 15;
$totalItems = count($filtered);
$totalPages = max(1, (int) ceil($totalItems / $perPage));
$page = max(1, min($totalPages, (int) ($_GET['page'] ?? 1)));
$departments = array_slice($filtered, ($page - 1) * $perPage, $perPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Departments - IT Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php Layout::renderNav($user, 'departments'); ?>
<div class="container py-4">
    <h1 class="h4 mb-2">Manage Departments</h1>
    <p class="text-muted small mb-3">Coordinators can only be appointed for: <strong><?= Layout::e(implode(', ', AdminService::COORDINATOR_ALLOWED_DEPARTMENTS)) ?></strong>.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= Layout::e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= Layout::e($success) ?></div><?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Create Department with New Coordinator Credentials</h2>
            <form method="POST" action="/admin/departments.php" class="row g-2">
                <?= SessionManager::csrfField() ?>
                <input type="hidden" name="action" value="create_with_coordinator">
                <div class="col-md-3">
                    <input type="text" name="name" class="form-control" maxlength="100" placeholder="Department Name" value="<?= Layout::e($createWithCoordValues['name']) ?>" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="coordinator_name" class="form-control" maxlength="255" placeholder="Coordinator Name" value="<?= Layout::e($createWithCoordValues['coordinator_name']) ?>" required>
                </div>
                <div class="col-md-3">
                    <input type="email" name="coordinator_email" class="form-control" maxlength="255" placeholder="coord.dept@rguktsklm.ac.in" value="<?= Layout::e($createWithCoordValues['coordinator_email']) ?>" required>
                </div>
                <div class="col-md-2">
                    <input type="password" name="coordinator_password" class="form-control" placeholder="Password (min 6)" minlength="6" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-success w-100">Create Both</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Add Department (Existing Coordinator)</h2>
            <form method="POST" action="/admin/departments.php" class="row g-2">
                <?= SessionManager::csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="col-md-5">
                    <input type="text" name="name" class="form-control" maxlength="100" placeholder="Department Name" value="<?= Layout::e($createValues['name']) ?>" required>
                </div>
                <div class="col-md-5">
                    <select name="coordinator_id" class="form-select">
                        <option value="">No Coordinator</option>
                        <?php foreach ($coordinators as $coord): ?>
                            <option value="<?= (int) $coord['id'] ?>" <?= (string) $coord['id'] === $createValues['coordinator_id'] ? 'selected' : '' ?>>
                                <?= Layout::e($coord['name']) ?> (<?= Layout::e($coord['email']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Create</button>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 mb-0">Existing Departments</h2>
        <form method="GET" action="/admin/departments.php" class="d-flex gap-2">
            <input type="search" name="q" value="<?= Layout::e($search) ?>" class="form-control form-control-sm" placeholder="Search department or coordinator..." style="width: 240px;">
            <button type="submit" class="btn btn-sm btn-outline-primary">Search</button>
            <?php if ($search !== ''): ?>
                <a href="/admin/departments.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($allDepartments)): ?>
        <div class="alert alert-info">No departments found. Create your first department above.</div>
    <?php elseif (empty($departments)): ?>
        <div class="alert alert-info">No departments match your search. <a href="/admin/departments.php" class="alert-link">Reset</a>.</div>
    <?php else: ?>
        <?php foreach ($departments as $d): ?>
            <form id="dept-<?= (int) $d['id'] ?>" method="POST" action="/admin/departments.php">
                <?= SessionManager::csrfField() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="department_id" value="<?= (int) $d['id'] ?>">
            </form>
        <?php endforeach; ?>

        <div class="table-responsive bg-white shadow-sm rounded">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Primary Coordinator</th>
                        <th>Active</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($departments as $d): ?>
                        <?php $formId = 'dept-' . (int) $d['id']; ?>
                        <tr>
                            <td>
                                <input type="text" form="<?= $formId ?>" name="name" maxlength="100" class="form-control form-control-sm" value="<?= Layout::e($d['name']) ?>" required>
                            </td>
                            <td>
                                <?php if (AdminService::isCoordinatorAllowedDepartment($d['name'])): ?>
                                    <select form="<?= $formId ?>" name="coordinator_id" class="form-select form-select-sm">
                                        <option value="">Unassigned</option>
                                        <?php foreach ($coordinators as $coord): ?>
                                            <option value="<?= (int) $coord['id'] ?>" <?= (int) ($d['coordinator_id'] ?? 0) === (int) $coord['id'] ? 'selected' : '' ?>>
                                                <?= Layout::e($coord['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="hidden" form="<?= $formId ?>" name="coordinator_id" value="">
                                    <span class="text-muted small">Not applicable</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="checkbox" form="<?= $formId ?>" name="is_active" class="form-check-input" <?= (int) $d['is_active'] === 1 ? 'checked' : '' ?>>
                            </td>
                            <td class="text-end">
                                <button type="submit" form="<?= $formId ?>" class="btn btn-sm btn-outline-primary">Save</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php Layout::renderPagination($page, $totalPages, ['q' => $search]); ?>
    <?php endif; ?>
</div>
<?php Layout::renderScripts(); ?>
</body>
</html>
