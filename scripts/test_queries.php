<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/AttendanceService.php';

echo "Testing AttendanceService Methods...\n";

// 1. calculateAttendanceStats
$calc = AttendanceService::calculateAttendanceStats(18, 2, 3, 1, 24);
echo "1. calculateAttendanceStats:\n";
print_r($calc);

// 2. getAdminClassOverview
$adminOverview = AttendanceService::getAdminClassOverview('2026-10-19');
echo "2. getAdminClassOverview for 2026-10-19 (Periods: " . count($adminOverview['periods']) . "):\n";
echo "KPI: ";
print_r($adminOverview['kpi']);

// 3. getAttendanceReports
$rep = AttendanceService::getAttendanceReports(['type' => 'student']);
echo "3. getAttendanceReports (Rows: " . $rep['total_rows'] . "):\n";
echo "Summary: ";
print_r($rep['summary']);

// 4. getDashboardStats
$dash = AttendanceService::getDashboardStats();
echo "4. getDashboardStats:\n";
echo "Scheduled today: {$dash['total_scheduled_today']}, Completed: {$dash['attendance_completed_today']}, Not taken: {$dash['attendance_not_taken_today']}, Overall %: {$dash['overall_attendance_pct']}%\n";

echo "\n✓ All new AttendanceService methods executed successfully!\n";
