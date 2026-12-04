<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Config\Env;

$user = SessionManager::user();
if ($user !== null) {
    header('Location: ' . AuthService::dashboardPathForRole($user['role']));
    exit;
}

$clientId = Env::get('GOOGLE_CLIENT_ID', '');
$allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in');
$isDev = Env::get('APP_ENV', 'production') === 'development';
$error = $_GET['error'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://accounts.google.com/gsi/client" async defer></script>
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4 text-center">
                    <h1 class="h4 mb-2">University Complaints System</h1>
                    <p class="text-muted small mb-4">Sign in with your <strong>@<?= htmlspecialchars((string) $allowedDomain) ?></strong> Google account.</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger text-start" role="alert">
                            <?= htmlspecialchars((string) $error) ?>
                        </div>
                    <?php endif; ?>

                    <div id="g_id_onload"
                         data-client_id="<?= htmlspecialchars((string) $clientId) ?>"
                         data-callback="handleCredentialResponse"
                         data-auto_prompt="false">
                    </div>
                    <div class="d-flex justify-content-center">
                        <div class="g_id_signin"
                             data-type="standard"
                             data-size="large"
                             data-theme="outline"
                             data-text="sign_in_with"
                             data-shape="rectangular"
                             data-logo_alignment="left">
                        </div>
                    </div>

                    <?php if ($isDev): ?>
                        <hr class="my-4">
                        <p class="text-muted small mb-2">Development Test Login</p>
                        <form method="POST" action="/auth/dev-login.php" class="text-start">
                            <div class="mb-2">
                                <label for="dev-email" class="form-label small mb-1">Email</label>
                                <input type="email" id="dev-email" name="email" class="form-control form-control-sm" placeholder="coord.plumbing@rguktsklm.ac.in" required>
                            </div>
                            <div class="mb-3">
                                <label for="dev-password" class="form-label small mb-1">Password</label>
                                <input type="password" id="dev-password" name="password" class="form-control form-control-sm" required>
                            </div>
                            <button type="submit" class="btn btn-outline-secondary btn-sm w-100">Sign In (Dev)</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function handleCredentialResponse(response) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/auth/google-callback.php';

    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'credential';
    input.value = response.credential;

    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}
</script>
</body>
</html>
