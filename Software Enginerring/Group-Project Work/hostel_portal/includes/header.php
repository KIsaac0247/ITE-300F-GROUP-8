<?php
$user = currentUser();
$flash = getFlash();
$pageTitle = $pageTitle ?? APP_NAME;
$logoUrl = getUstedLogoUrl();
$currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <div class="brand">
            <a href="<?= e(BASE_URL) ?>/index.php" class="brand-logo-link">
                <img src="<?= e($logoUrl) ?>" alt="USTED Logo" class="brand-logo-img">
                <span class="brand-text-stack">
                    <strong class="brand-title"><?= e(APP_NAME) ?></strong>
                    <small class="brand-subtext"><?= e(UNIVERSITY_SHORT_NAME) ?></small>
                    <span class="semester-pill"><?= e(getCurrentAcademicYear()) ?></span>
                </span>
            </a>
        </div>
        <nav class="nav-links">
            <a href="<?= e(BASE_URL) ?>/register.php?view=rules" class="<?= str_ends_with($currentUri, '/register.php?view=rules') ? 'active' : '' ?>">Rules &amp; Terms</a>
            <?php if ($user): ?>
                <?php if ($user['role'] === 'student'): ?>
                    <a href="<?= e(BASE_URL) ?>/student/dashboard.php" class="<?= str_ends_with($currentUri, '/student/dashboard.php') ? 'active' : '' ?>">Dashboard</a>
                    <a href="<?= e(BASE_URL) ?>/student/rooms.php" class="<?= str_ends_with($currentUri, '/student/rooms.php') ? 'active' : '' ?>">Browse Rooms</a>
                    <a href="<?= e(BASE_URL) ?>/student/tickets.php" class="<?= str_ends_with($currentUri, '/student/tickets.php') ? 'active' : '' ?>">Maintenance Issues</a>
                <?php elseif ($user['role'] === 'porter'): ?>
                    <a href="<?= e(BASE_URL) ?>/porter/dashboard.php" class="<?= str_ends_with($currentUri, '/porter/dashboard.php') ? 'active' : '' ?>">Porter Lodge</a>
                <?php elseif ($user['role'] === 'admin'): ?>
                    <a href="<?= e(BASE_URL) ?>/admin/dashboard.php" class="<?= str_ends_with($currentUri, '/admin/dashboard.php') ? 'active' : '' ?>">Admin Console</a>
                <?php endif; ?>
                <span class="user-badge" title="<?= e($user['full_name']) ?> (<?= e(ucfirst($user['role'])) ?>)"><?= e($user['full_name']) ?> (<?= e(ucfirst($user['role'])) ?>)</span>
                <a href="<?= e(BASE_URL) ?>/index.php?action=logout" class="btn-logout">Logout</a>
            <?php else: ?>
                <a href="<?= e(BASE_URL) ?>/index.php" class="<?= (str_ends_with($currentUri, '/index.php') || str_ends_with($currentUri, '/register.php') || rtrim($currentUri, '/') === BASE_URL) ? 'active' : '' ?>">Login / Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="container main-content">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
