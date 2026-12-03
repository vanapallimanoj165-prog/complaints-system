<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Admin\AdminService;
use App\Auth\AuthMiddleware;
use App\Config\Database;
use Throwable;

$user = AuthMiddleware::requireRole(['admin']);
$adminService = new AdminService(Database::getConnection());

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'create') {
            $coordId = isset($_POST['coordinator_id']) && $_POST['coordinator_id'] !== '' ? (int) $_POST['coordinator_id'] : null;
            $adminService->createDepartment((string) ($_POST['name'] ?? ''), $coordId);
            $success = 'Department created.';
        } elseif ($action === 'update') {
            $coordId = isset($_POST['coordinator_id']) && $_POST['coordinator_id'] !== '' ? (int) $_POST['coordinator_id'] : null;
            $adminService->updateDepartment(
                (int) ($_POST['department_id'] ?? 0),
                (string) ($_POST['name'] ?? ''),
                $coordId,
                isset($_POST['is_active'])
            );
            $success = 'Department updated.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$departments = $adminService->getAllDepartments();
$coordinators = $adminService->getActiveCoordinators();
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
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/admin/dashboard.php">IT Admin Portal</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/admin/users.php" class="btn btn-outline-light btn-sm">Users</a>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <h1 class="h4 mb-3">Manage Departments</h1>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Add Department</h2>
            <form method="POST" action="/admin/departments.php" class="row g-2">
                <input type="hidden" name="action" value="create">
                <div class="col-md-5">
                    <input type="text" name="name" class="form-control" placeholder="Department Name" required>
                </div>
                <div class="col-md-5">
                    <select name="coordinator_id" class="form-select">
                        <option value="">No Coordinator</option>
                        <?php foreach ($coordinators as $coord): ?>
                            <option value="<?= (int) $coord['id'] ?>"><?= htmlspecialchars($coord['name']) ?> (<?= htmlspecialchars($coord['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Create</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive bg-white shadow-sm rounded">
        <table class="table table-hover mb-0">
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
                    <tr>
                        <form method="POST" action="/admin/departments.php">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="department_id" value="<?= (int) $d['id'] ?>">
                            <td>
                                <input type="text" name="name" class="form-control form-control-sm" value="<?= htmlspecialchars($d['name']) ?>" required>
                            </td>
                            <td>
                                <select name="coordinator_id" class="form-select form-select-sm">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($coordinators as $coord): ?>
                                        <option value="<?= (int) $coord['id'] ?>" <?= (int) ($d['coordinator_id'] ?? 0) === (int) $coord['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($coord['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="checkbox" name="is_active" class="form-check-input" <?= (int) $d['is_active'] === 1 ? 'checked' : '' ?>>
                            </td>
                            <td>
                                <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
