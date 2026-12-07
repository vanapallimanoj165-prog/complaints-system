<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Config\Env;
use App\View\Layout;

$user = SessionManager::user();
if ($user !== null) {
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
}

$allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in');
$isDev = Env::get('APP_ENV', 'production') === 'development';
$error = SessionManager::getFlash('staff_login_error');
$action = $isDev ? '/auth/dev-login.php' : '/auth/password-login.php';
$heading = $isDev ? 'Staff / Dev Sign In' : 'Staff & Admin Sign In';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Login - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-1 text-center"><?= Layout::e($heading) ?></h1>
                    <p class="text-muted small mb-4 text-center">For Coordinators, Management, and IT Administrators.</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= Layout::e($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= Layout::e($action) ?>">
                        <?= SessionManager::csrfField() ?>
                        <div class="mb-3">
                            <label for="staff-email" class="form-label small mb-1">Email</label>
                            <input type="email" id="staff-email" name="email" class="form-control" placeholder="user@<?= Layout::e((string) $allowedDomain) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="staff-password" class="form-label small mb-1">Password</label>
                            <input type="password" id="staff-password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Sign In</button>
                    </form>

                    <hr class="my-4">
                    <p class="text-muted small text-center mb-0">
                        Student? <a href="/login.php" class="text-decoration-none fw-semibold">Sign in with Google</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
