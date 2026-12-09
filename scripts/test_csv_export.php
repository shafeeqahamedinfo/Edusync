<?php
require_once __DIR__ . '/../services/AttendanceService.php';
ob_start();
try {
    AttendanceService::exportAttendanceCSV(['type' => 'student'], 'Admin', null);
} catch (Throwable $e) {}
$out = ob_get_clean();
echo "CSV Length: " . strlen($out) . "\n";
echo "Starts with BOM: " . (str_starts_with($out, chr(0xEF).chr(0xBB).chr(0xBF)) ? 'YES' : 'NO') . "\n";
echo "First 200 chars:\n" . substr($out, 0, 200) . "\n";
