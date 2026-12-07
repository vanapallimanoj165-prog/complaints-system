<?php

declare(strict_types=1);

namespace App\View;

use App\Auth\AuthService;
use App\Auth\SessionManager;
use PDOException;
use Throwable;

final class Layout
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function statusBadge(string $status): string
    {
        $map = [
            'SUBMITTED' => ['bg-primary', 'Submitted'],
            'IN_PROGRESS' => ['bg-info text-dark', 'In Progress'],
            'ESCALATED' => ['bg-warning text-dark', 'Escalated'],
            'RETURNED' => ['bg-secondary', 'Returned'],
            'RESOLVED' => ['bg-success', 'Resolved'],
        ];
        [$class, $label] = $map[$status] ?? ['bg-secondary', $status];
        return '<span class="badge ' . $class . '">' . self::e($label) . '</span>';
    }

    public static function priorityBadge(string $priority): string
    {
        $map = [
            'URGENT' => ['bg-danger', 'Urgent'],
            'HIGH' => ['bg-warning text-dark', 'High'],
            'MEDIUM' => ['bg-primary', 'Medium'],
            'LOW' => ['bg-secondary', 'Low'],
        ];
        [$class, $label] = $map[$priority] ?? ['bg-secondary', $priority];
        return '<span class="badge ' . $class . '">' . self::e($label) . '</span>';
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function renderNav(array $user, string $active = ''): void
    {
        $role = (string) ($user['role'] ?? '');
        $dashboardPath = AuthService::dashboardPathForRole($role);
        $brandTitle = match ($role) {
            'student' => 'Student Portal',
            'coordinator' => 'Coordinator Portal',
            'management' => 'Management Portal',
            'admin' => 'IT Admin Portal',
            default => 'Complaints System',
        };

        $links = match ($role) {
            'student' => [
                ['key' => 'dashboard', 'href' => '/student/dashboard.php', 'label' => 'Dashboard'],
                ['key' => 'complaints', 'href' => '/student/my-complaints.php', 'label' => 'My Complaints'],
                ['key' => 'raise', 'href' => '/student/raise-complaint.php', 'label' => 'Raise Complaint', 'btn' => true],
            ],
            'coordinator' => [
                ['key' => 'dashboard', 'href' => '/coordinator/dashboard.php', 'label' => 'Dashboard'],
                ['key' => 'complaints', 'href' => '/coordinator/complaints.php', 'label' => 'Assigned Complaints'],
            ],
            'management' => [
                ['key' => 'dashboard', 'href' => '/management/dashboard.php', 'label' => 'Dashboard'],
                ['key' => 'complaints', 'href' => '/management/complaints.php', 'label' => 'All Complaints'],
            ],
            'admin' => [
                ['key' => 'dashboard', 'href' => '/admin/dashboard.php', 'label' => 'Dashboard'],
                ['key' => 'departments', 'href' => '/admin/departments.php', 'label' => 'Departments'],
                ['key' => 'users', 'href' => '/admin/users.php', 'label' => 'Users'],
                ['key' => 'notifications', 'href' => '/admin/notifications.php', 'label' => 'Notifications'],
            ],
            default => [],
        };

        $displayName = (string) ($user['name'] ?? '');
        $rollNumber = trim((string) ($user['roll_number'] ?? ''));
        if ($rollNumber !== '') {
            $displayName .= ' (' . $rollNumber . ')';
        }
        $navId = 'mainNavbar';
        ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="<?= self::e($dashboardPath) ?>"><?= self::e($brandTitle) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $navId ?>" aria-controls="<?= $navId ?>" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="<?= $navId ?>">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php foreach ($links as $link): ?>
                    <?php $isActive = $active === $link['key']; ?>
                    <li class="nav-item">
                        <?php if (!empty($link['btn'])): ?>
                            <a class="btn btn-primary btn-sm ms-lg-2 my-1 my-lg-0" href="<?= self::e($link['href']) ?>"><?= self::e($link['label']) ?></a>
                        <?php else: ?>
                            <a class="nav-link <?= $isActive ? 'active fw-semibold' : '' ?>" href="<?= self::e($link['href']) ?>"><?= self::e($link['label']) ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-3">
                <span class="navbar-text text-light small mb-0">
                    <?= self::e($displayName) ?>
                    <span class="badge bg-secondary ms-1 text-uppercase"><?= self::e($role) ?></span>
                </span>
                <form method="POST" action="/logout.php" class="m-0">
                    <?= SessionManager::csrfField() ?>
                    <button type="submit" class="btn btn-outline-light btn-sm">Logout</button>
                </form>
            </div>
        </div>
    </div>
</nav>
        <?php
    }

    /**
     * @param array<string, mixed>|null $user
     */
    public static function renderErrorPage(int $statusCode, string $title, string $message, ?array $user = null): never
    {
        http_response_code($statusCode);
        $backHref = $user !== null ? AuthService::dashboardPathForRole((string) ($user['role'] ?? '')) : '/login.php';
        $backLabel = $user !== null ? 'Back to Dashboard' : 'Go to Login';
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= self::e($title) ?> - University Complaints System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-body p-4 text-center">
                    <div class="display-5 fw-bold text-danger mb-2"><?= (int) $statusCode ?></div>
                    <h1 class="h4 mb-2"><?= self::e($title) ?></h1>
                    <p class="text-muted mb-4"><?= self::e($message) ?></p>
                    <a href="<?= self::e($backHref) ?>" class="btn btn-primary"><?= self::e($backLabel) ?></a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
        <?php
        exit;
    }

    public static function safeErrorMessage(Throwable $e, string $fallback = 'An unexpected error occurred. Please try again.'): string
    {
        if ($e instanceof PDOException) {
            error_log('Database error: ' . $e->getMessage());
            return $fallback;
        }
        if ($e instanceof \Error) {
            error_log('Internal error: ' . $e->getMessage());
            return $fallback;
        }
        return $e->getMessage() !== '' ? $e->getMessage() : $fallback;
    }

    /**
     * @param array<string, string|int|null> $queryParams
     */
    public static function renderPagination(int $page, int $totalPages, array $queryParams = []): void
    {
        if ($totalPages <= 1) {
            return;
        }
        $buildUrl = static function (int $targetPage) use ($queryParams): string {
            $params = array_filter($queryParams, static fn ($v) => $v !== null && $v !== '');
            $params['page'] = $targetPage;
            return '?' . http_build_query($params);
        };
        ?>
<nav aria-label="Page navigation" class="mt-3">
    <ul class="pagination pagination-sm justify-content-end mb-0">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $page > 1 ? self::e($buildUrl($page - 1)) : '#' ?>">Previous</a>
        </li>
        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= self::e($buildUrl($p)) ?>"><?= $p ?></a>
            </li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $page < $totalPages ? self::e($buildUrl($page + 1)) : '#' ?>">Next</a>
        </li>
    </ul>
</nav>
        <?php
    }

    public static function renderScripts(): void
    {
        echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>' . "\n";
    }
}
