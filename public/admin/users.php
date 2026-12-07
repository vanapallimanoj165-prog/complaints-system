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
    error_log('Admin users init error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Users', 'We could not load users right now. Please try again.', $user);
}

$error = null;
$success = null;
$formValues = ['email' => '', 'name' => '', 'role' => 'coordinator', 'roll_number' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        SessionManager::verifyCsrfOrFail(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null);
        if ($action === 'create') {
            $formValues['email'] = (string) ($_POST['email'] ?? '');
            $formValues['name'] = (string) ($_POST['name'] ?? '');
            $formValues['role'] = (string) ($_POST['role'] ?? 'coordinator');
            $formValues['roll_number'] = (string) ($_POST['roll_number'] ?? '');

            $adminService->createUser(
                $formValues['email'],
                $formValues['name'],
                $formValues['role'],
                $formValues['roll_number'] !== '' ? $formValues['roll_number'] : null,
                isset($_POST['password']) && $_POST['password'] !== '' ? (string) $_POST['password'] : null
            );
            $success = 'User created.';
            $formValues = ['email' => '', 'name' => '', 'role' => 'coordinator', 'roll_number' => ''];
        } elseif ($action === 'set_password') {
            $adminService->setUserPassword((int) ($_POST['user_id'] ?? 0), (string) ($_POST['password'] ?? ''));
            $success = 'Password updated.';
        } elseif ($action === 'toggle_active') {
            $adminService->setUserActive(
                (int) ($_POST['user_id'] ?? 0),
                (bool) ($_POST['is_active'] ?? 0),
                (int) $user['id']
            );
            $success = 'User status updated.';
        } else {
            throw new RuntimeException('Invalid action.');
        }
    } catch (Throwable $e) {
        $error = Layout::safeErrorMessage($e, 'Unable to update user. Please check your inputs.');
    }
}

$allowedRoles = ['student', 'coordinator', 'management', 'admin'];
$roleFilter = isset($_GET['role']) && in_array($_GET['role'], $allowedRoles, true) ? $_GET['role'] : '';
$search = trim((string) ($_GET['q'] ?? ''));

try {
    $allUsers = $adminService->getAllUsers();
} catch (Throwable $e) {
    error_log('Admin users load error: ' . $e->getMessage());
    Layout::renderErrorPage(500, 'Unable to Load Users', 'We could not load users right now. Please try again.', $user);
}

$filtered = array_values(array_filter($allUsers, static function (array $u) use ($roleFilter, $search): bool {
    if ($roleFilter !== '' && $u['role'] !== $roleFilter) {
        return false;
    }
    if ($search !== '') {
        $needle = mb_strtolower($search);
        $haystack = mb_strtolower($u['name'] . ' ' . $u['email'] . ' ' . ($u['roll_number'] ?? ''));
        if (!str_contains($haystack, $needle)) {
            return false;
        }
    }
    return true;
}));

$perPage = 15;
$totalItems = count($filtered);
$totalPages = max(1, (int) ceil($totalItems / $perPage));
$page = max(1, min($totalPages, (int) ($_GET['page'] ?? 1)));
$users = array_slice($filtered, ($page - 1) * $perPage, $perPage);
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
<?php Layout::renderNav($user, 'users'); ?>
<div class="container py-4">
    <h1 class="h4 mb-3">Manage Users</h1>
    <?php if ($error): ?><div class="alert alert-danger"><?= Layout::e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= Layout::e($success) ?></div><?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Add User</h2>
            <form method="POST" action="/admin/users.php" class="row g-2" id="createUserForm">
                <?= SessionManager::csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="col-md-3">
                    <input type="email" name="email" maxlength="255" class="form-control" placeholder="user@rguktsklm.ac.in" value="<?= Layout::e($formValues['email']) ?>" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="name" maxlength="255" class="form-control" placeholder="Full Name" value="<?= Layout::e($formValues['name']) ?>" required>
                </div>
                <div class="col-md-2">
                    <select name="role" id="createRoleSelect" class="form-select" required>
                        <option value="coordinator" <?= $formValues['role'] === 'coordinator' ? 'selected' : '' ?>>Coordinator</option>
                        <option value="management" <?= $formValues['role'] === 'management' ? 'selected' : '' ?>>Management</option>
                        <option value="admin" <?= $formValues['role'] === 'admin' ? 'selected' : '' ?>>IT Admin</option>
                        <option value="student" <?= $formValues['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                    </select>
                </div>
                <div class="col-md-3" id="rollFieldWrap" style="display: none;">
                    <input type="text" name="roll_number" id="rollInput" class="form-control" placeholder="Roll No (e.g. S220001)" value="<?= Layout::e($formValues['roll_number']) ?>">
                </div>
                <div class="col-md-3" id="passwordFieldWrap">
                    <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Password (min 6, optional)" minlength="6">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Create</button>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h2 class="h6 mb-0">Users (<?= $totalItems ?>)</h2>
        <form method="GET" action="/admin/users.php" class="d-flex flex-wrap gap-2">
            <select name="role" class="form-select form-select-sm" style="width: auto;">
                <option value="">All Roles</option>
                <?php foreach ($allowedRoles as $r): ?>
                    <option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="q" value="<?= Layout::e($search) ?>" class="form-control form-control-sm" placeholder="Search name, email, roll..." style="width: 220px;">
            <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
            <?php if ($roleFilter !== '' || $search !== ''): ?>
                <a href="/admin/users.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($users)): ?>
        <div class="alert alert-info">No users match your current filter.</div>
    <?php else: ?>
        <div class="table-responsive bg-white shadow-sm rounded">
            <table class="table table-hover align-middle mb-0">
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
                        <?php $isSelf = (int) $u['id'] === (int) $user['id']; ?>
                        <tr>
                            <td><?= Layout::e($u['name']) ?><?= $isSelf ? ' <span class="badge bg-light text-dark border">You</span>' : '' ?></td>
                            <td><?= Layout::e($u['email']) ?></td>
                            <td><span class="badge bg-info text-dark"><?= Layout::e($u['role']) ?></span></td>
                            <td><?= Layout::e((string) ($u['roll_number'] ?? '-')) ?></td>
                            <td>
                                <?= (int) ($u['has_password'] ?? 0) === 1
                                    ? '<span class="badge bg-primary">Set</span>'
                                    : '<span class="badge bg-light text-dark border">None</span>' ?>
                            </td>
                            <td><?= (int) $u['is_active'] === 1 ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                            <td class="d-flex flex-wrap gap-1 align-items-center">
                                <?php if ($u['role'] !== 'student'): ?>
                                    <form method="POST" action="/admin/users.php" class="d-inline-flex gap-1">
                                        <?= SessionManager::csrfField() ?>
                                        <input type="hidden" name="action" value="set_password">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="password" name="password" class="form-control form-control-sm" style="width: 130px;" placeholder="New password" minlength="6" required>
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Set</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!$isSelf): ?>
                                    <form method="POST" action="/admin/users.php" class="d-inline">
                                        <?= SessionManager::csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="is_active" value="<?= (int) $u['is_active'] === 1 ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                                            <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php Layout::renderPagination($page, $totalPages, ['role' => $roleFilter, 'q' => $search]); ?>
    <?php endif; ?>
</div>
<script>
(function () {
    const roleSelect = document.getElementById('createRoleSelect');
    const rollWrap = document.getElementById('rollFieldWrap');
    const rollInput = document.getElementById('rollInput');
    const passWrap = document.getElementById('passwordFieldWrap');
    const passInput = document.getElementById('passwordInput');

    function syncFields() {
        const isStudent = roleSelect.value === 'student';
        rollWrap.style.display = isStudent ? '' : 'none';
        rollInput.required = isStudent;
        passWrap.style.display = isStudent ? 'none' : '';
        if (isStudent) {
            passInput.value = '';
        }
    }
    roleSelect.addEventListener('change', syncFields);
    syncFields();
})();
</script>
<?php Layout::renderScripts(); ?>
</body>
</html>
