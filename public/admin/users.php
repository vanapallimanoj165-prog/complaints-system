<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Admin\AdminService;
use App\Auth\AuthMiddleware;
use App\Auth\SessionManager;
use App\Config\Database;
use Throwable;

$user = AuthMiddleware::requireRole(['admin']);
$adminService = new AdminService(Database::getConnection());

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'create') {
            $adminService->createUser(
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['role'] ?? 'student'),
                isset($_POST['roll_number']) && $_POST['roll_number'] !== '' ? (string) $_POST['roll_number'] : null,
                isset($_POST['password']) && $_POST['password'] !== '' ? (string) $_POST['password'] : null
            );
            $success = 'User created.';
        } elseif ($action === 'set_password') {
            $adminService->setUserPassword((int) ($_POST['user_id'] ?? 0), (string) ($_POST['password'] ?? ''));
            $success = 'Password updated.';
        } elseif ($action === 'toggle_active') {
            $adminService->setUserActive((int) ($_POST['user_id'] ?? 0), (bool) ($_POST['is_active'] ?? 0));
            $success = 'User status updated.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$users = $adminService->getAllUsers();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - IT Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/admin/dashboard.php">IT Admin Portal</a>
        <div class="d-flex align-items-center text-white gap-3">
            <a href="/admin/departments.php" class="btn btn-outline-light btn-sm">Departments</a>
            <a href="/logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container py-4">
    <h1 class="h4 mb-3">Manage Users</h1>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Add Administrator / Staff</h2>
            <form method="POST" action="/admin/users.php" class="row g-2">
                <?= SessionManager::csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="col-md-3">
                    <input type="email" name="email" class="form-control" placeholder="user@rguktsklm.ac.in" required>
                </div>
                <div class="col-md-3">
                    <input type="text" name="name" class="form-control" placeholder="Full Name" required>
                </div>
                <div class="col-md-2">
                    <select name="role" class="form-select" required>
                        <option value="coordinator">Coordinator</option>
                        <option value="management">Management</option>
                        <option value="admin">IT Admin</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="password" name="password" class="form-control" placeholder="Password (min 6)" minlength="6">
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
                    <th>Email</th>
                    <th>Role</th>
                    <th>Roll Number</th>
                    <th>Password</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['name']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><span class="badge bg-info text-dark"><?= htmlspecialchars($u['role']) ?></span></td>
                        <td><?= htmlspecialchars((string) ($u['roll_number'] ?? '-')) ?></td>
                        <td>
                            <?= (int) ($u['has_password'] ?? 0) === 1
                                ? '<span class="badge bg-primary">Set</span>'
                                : '<span class="badge bg-light text-dark border">None</span>' ?>
                        </td>
                        <td><?= (int) $u['is_active'] === 1 ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                        <td class="d-flex gap-1 align-items-center">
                            <?php if ($u['role'] !== 'student'): ?>
                                <form method="POST" action="/admin/users.php" class="d-inline-flex gap-1">
                                    <?= SessionManager::csrfField() ?>
                                    <input type="hidden" name="action" value="set_password">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="password" name="password" class="form-control form-control-sm" style="width: 130px;" placeholder="New password" minlength="6" required>
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Set</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="/admin/users.php" class="d-inline">
                                <?= SessionManager::csrfField() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= (int) $u['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                    <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
