<?php
/**
 * EduSync Global Layout Header
 */
if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/role.php';

$pageTitle = $pageTitle ?? 'EduSync - Smart Academic & Attendance System';
$currentUser = getCurrentUser();
$role = $currentUser['role_name'] ?? 'Guest';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <script>
        window.APP_BASE_PATH = <?= json_encode(APP_BASE_PATH) ?>;
        (function() {
            if (window.APP_BASE_PATH && typeof window.fetch === 'function') {
                var origFetch = window.fetch.bind(window);
                var bp = window.APP_BASE_PATH;
                window.fetch = function(input, init) {
                    if (typeof input === 'string' && input.charAt(0) === '/' && input.indexOf('//') !== 0 && input.indexOf(bp + '/') !== 0) {
                        if (/^\/(api|assets|uploads|student|faculty|admin|login\.php|logout\.php)/.test(input)) {
                            input = bp + input;
                        }
                    }
                    return origFetch(input, init);
                };
            }
            try {
                var saved = localStorage.getItem('edusync_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var theme = saved || (prefersDark ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>
    <title><?= htmlspecialchars($pageTitle) ?></title>
    
    <!-- Meta SEO & PWA Manifest -->
    <meta name="description" content="EduSync - Integrated Smart Academic Management, Secure Dynamic QR Attendance, Geo-Fencing, and Interactive Real-Time Classroom System.">
    <meta name="theme-color" content="#1d4ed8">
    <link rel="manifest" href="<?= APP_BASE_PATH ?>/manifest.json">

    <!-- Preconnect & Non-Blocking Fonts -->
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" media="print" onload="this.media='all'">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Design Tokens & Dashboard Styles -->
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/responsive.css?v=<?= filemtime(__DIR__ . '/../assets/css/responsive.css') ?>">
    <?php
        $_curPage = basename($_SERVER['PHP_SELF'] ?? '');
        $_needsTimetableCss = in_array($_curPage, ['timetable.php', 'dashboard.php', 'attendance.php'], true);
        $_needsChartJs = in_array($_curPage, ['dashboard.php', 'performance.php', 'reports.php', 'academic-reports.php', 'attendance.php'], true);
        $_needsQrCode = in_array($_curPage, ['attendance.php', 'start-attendance.php', 'start-classroom.php', 'dashboard.php'], true);
        $_needsQrScan = ($_curPage === 'scan-attendance.php');
        $_needsPdfJs = in_array($_curPage, ['start-classroom.php', 'classroom.php', 'presentation.php'], true);
    ?>
    <?php if ($_needsTimetableCss): ?>
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/timetable-grid.css?v=20261206b">
    <?php endif; ?>

    <!-- Conditional Third Party Libraries (Avoid blocking pages that don't use them) -->
    <?php if ($_needsChartJs): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <?php endif; ?>
    <?php if ($_needsQrCode): ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <?php endif; ?>
    <?php if ($_needsQrScan): ?>
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <?php endif; ?>
    <?php if ($_needsPdfJs): ?>
    <script src="<?= APP_BASE_PATH ?>/assets/js/vendor/pdf.min.js"></script>
    <script>
        if (window.pdfjsLib) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = '<?= APP_BASE_PATH ?>/assets/js/vendor/pdf.worker.min.js';
        }
    </script>
    <?php endif; ?>
</head>
<body>
<?php if (isLoggedIn()): ?>
<div class="app-container">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/navbar.php'; ?>
        <main class="content-body">
<?php endif; ?>
