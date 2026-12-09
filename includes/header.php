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
        (function() {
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
    <link rel="manifest" href="/edu/manifest.json">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Design Tokens & Dashboard Styles -->
    <link rel="stylesheet" href="/edu/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="stylesheet" href="/edu/assets/css/dashboard.css?v=20261206b">
    <link rel="stylesheet" href="/edu/assets/css/responsive.css?v=20261206b">
    <link rel="stylesheet" href="/edu/assets/css/timetable-grid.css?v=20261206b">

    <!-- Third Party Core Libraries -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script src="/edu/assets/js/vendor/pdf.min.js"></script>
    <script>
        if (window.pdfjsLib) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/edu/assets/js/vendor/pdf.worker.min.js';
        }
    </script>
</head>
<body>
<?php if (isLoggedIn()): ?>
<div class="app-container">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/navbar.php'; ?>
        <main class="content-body">
<?php endif; ?>
