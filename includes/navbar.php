<?php
/**
 * EduSync Top Navigation Bar (Mobile App Header, Theme Toggle, Profile Dropdown & Breadcrumb)
 */
$currentUser = getCurrentUser();
$role = $currentUser['role_name'] ?? 'User';
?>
<header class="app-header">
    <div class="header-left">
        <a href="/<?= strtolower($role) ?>/dashboard.php" class="d-flex d-lg-none align-items-center gap-2 text-decoration-none me-1">
            <span class="brand-icon" style="width:30px;height:30px;font-size:0.95rem;"><i class="bi bi-mortarboard-fill"></i></span>
            <strong class="text-dark" style="font-size:0.95rem;">EduSync</strong>
        </a>
        <button type="button" class="btn btn-sm btn-light border d-none d-lg-inline-flex align-items-center justify-content-center sidebar-desktop-toggle" aria-label="Collapse Sidebar" style="width:36px;height:36px;">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>
        <div class="header-title d-none d-sm-block">
            <h4><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h4>
            <div class="header-breadcrumb small text-muted" style="font-size:0.74rem;">
                <span>EduSync</span> &rsaquo; <span><?= htmlspecialchars($role) ?></span> &rsaquo; <span class="text-primary fw-semibold"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></span>
            </div>
        </div>
    </div>

    <div class="header-right">
        <?php if ($role === 'Faculty'): ?>
            <a href="<?= APP_BASE_PATH ?>/faculty/start-attendance.php" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
                <i class="bi bi-qr-code"></i><span>Start QR</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php" class="btn btn-sm btn-outline-primary d-none d-lg-inline-flex align-items-center gap-1">
                <i class="bi bi-broadcast"></i><span>Start Classroom</span>
            </a>
        <?php elseif ($role === 'Student'): ?>
            <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
                <i class="bi bi-qr-code-scan"></i><span>Scan QR</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-sm btn-outline-primary d-none d-lg-inline-flex align-items-center gap-1">
                <i class="bi bi-box-arrow-in-right"></i><span>Join Class</span>
            </a>
        <?php endif; ?>

        <!-- Light / Dark Theme Toggle -->
        <button type="button" class="btn btn-light border d-flex align-items-center justify-content-center rounded-circle" id="themeToggleBtn" aria-label="Toggle Light/Dark Theme" style="width:36px;height:36px;" title="Toggle Light/Dark Mode">
            <i class="bi bi-moon-stars" id="themeToggleIcon"></i>
        </button>

        <!-- User Profile Dropdown -->
        <div class="dropdown">
            <button class="btn btn-light d-flex align-items-center gap-2 p-1 pe-2 rounded-pill border" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <div class="avatar-circle" style="width:30px; height:30px; font-size:0.82rem;">
                    <?= strtoupper(substr($currentUser['username'] ?? 'U', 0, 1)) ?>
                </div>
                <span class="small fw-semibold text-dark d-none d-sm-inline"><?= htmlspecialchars($currentUser['username'] ?? 'Account') ?></span>
                <i class="bi bi-chevron-down text-muted small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2 mt-2">
                <li class="px-3 py-2 border-bottom mb-2">
                    <div class="fw-bold text-dark"><?= htmlspecialchars($currentUser['profile']['name'] ?? $currentUser['username'] ?? 'User') ?></div>
                    <div class="text-muted small"><?= htmlspecialchars($currentUser['email'] ?? '') ?></div>
                    <span class="badge badge-custom badge-primary mt-1"><?= htmlspecialchars($role) ?></span>
                </li>
                <?php if ($role === 'Student'): ?>
                    <li><a class="dropdown-item rounded small" href="<?= APP_BASE_PATH ?>/student/profile.php"><i class="bi bi-person me-2"></i>View Profile</a></li>
                    <li><a class="dropdown-item rounded small" href="<?= APP_BASE_PATH ?>/student/performance.php"><i class="bi bi-speedometer2 me-2"></i>My Performance</a></li>
                <?php elseif ($role === 'Faculty'): ?>
                    <li><a class="dropdown-item rounded small" href="<?= APP_BASE_PATH ?>/faculty/profile.php"><i class="bi bi-person-workspace me-2"></i>View Profile / Desk</a></li>
                    <li><a class="dropdown-item rounded small" href="<?= APP_BASE_PATH ?>/faculty/mentor.php"><i class="bi bi-person-heart me-2"></i>Mentor &amp; Mentee</a></li>
                <?php elseif ($role === 'Admin'): ?>
                    <li><a class="dropdown-item rounded small" href="<?= APP_BASE_PATH ?>/admin/settings.php"><i class="bi bi-gear me-2"></i>Account Settings</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item rounded small text-danger" href="<?= APP_BASE_PATH ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
        </div>
    </div>
</header>
