<?php
/**
 * Cron / Automation Task: Daily Period Attendance Session Preparation
 * Usage:
 *   CLI: php.exe cron/generate_daily_attendance.php [--date=YYYY-MM-DD]
 *   HTTP: /cron/generate_daily_attendance.php?token=edusync_cron_secret
 * 
 * Prepares scheduled period attendance sessions for published timetables idempotently.
 * Excludes breaks, free periods, and cancelled slots.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/AttendanceService.php';

$isCli = (php_sapi_name() === 'cli');

// Date parsing
$targetDate = date('Y-m-d');
if ($isCli) {
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--date=')) {
            $targetDate = substr($arg, 7);
        }
    }
} else {
    // Basic HTTP access token validation
    $token = $_GET['token'] ?? '';
    if ($token !== 'edusync_cron_secret' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden']);
        exit;
    }
    if (!empty($_GET['date'])) {
        $targetDate = trim($_GET['date']);
    }
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
    $targetDate = date('Y-m-d');
}

try {
    $created = AttendanceService::ensureDailySessions($targetDate);
    $dayName = date('l', strtotime($targetDate));

    $msg = "Daily attendance session preparation completed for {$targetDate} ({$dayName}). Created {$created} new sessions.";
    logAudit(null, 'CRON_GENERATE_SESSIONS', 'attendance_sessions', null, $msg);

    if ($isCli) {
        echo "[EduSync Cron] {$msg}\n";
    } else {
        header('Content-Type: application/json');
        echo json_encode([
            'success'      => true,
            'date'         => $targetDate,
            'day_of_week'  => $dayName,
            'new_sessions' => $created,
            'message'      => $msg
        ]);
    }
} catch (Exception $e) {
    if ($isCli) {
        echo "[EduSync Cron Error] " . $e->getMessage() . "\n";
    } else {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}
