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

$clientId = trim((string) Env::get('GOOGLE_CLIENT_ID', ''));
$isGoogleConfigured = $clientId !== '' && $clientId !== 'your-google-client-id.apps.googleusercontent.com';
$allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in');
$error = SessionManager::getFlash('login_error');
$csrfToken = SessionManager::csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Login - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php if ($isGoogleConfigured): ?>
        <script src="https://accounts.google.com/gsi/client" async defer></script>
    <?php endif; ?>
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4 text-center">
                    <h1 class="h4 mb-2">University Complaints System</h1>
                    <p class="text-muted small mb-4">Student Sign In with your <strong>@<?= Layout::e((string) $allowedDomain) ?></strong> Google account.</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger text-start" role="alert">
                            <?= Layout::e($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($isGoogleConfigured): ?>
                        <div id="g_id_onload"
                             data-client_id="<?= Layout::e($clientId) ?>"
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
                    <?php else: ?>
                        <div class="alert alert-info text-start small mb-0" role="alert">
                            Google Sign-In is not configured yet. Please contact IT Admin.
                        </div>
                    <?php endif; ?>

                    <hr class="my-4">
                    <p class="text-muted small mb-0">
                        Coordinator, Management, or IT Admin?
                        <a href="/staff-login.php" class="text-decoration-none fw-semibold">Staff Sign In</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($isGoogleConfigured): ?>
<script>
function handleCredentialResponse(response) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/auth/google-callback.php';

    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = '_csrf';
    csrf.value = <?= json_encode($csrfToken) ?>;

    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'credential';
    input.value = response.credential;

    form.appendChild(csrf);
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}
</script>
<?php endif; ?>
</body>
</html>
