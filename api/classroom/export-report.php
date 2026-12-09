<?php
/**
 * API: Export Live Classroom Final Attendance Report (CSV or Printable PDF View)
 * Method: GET ?session_id=...&format=csv|pdf
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$sessionId = (int)($_GET['session_id'] ?? 0);
$format = strtolower(trim((string)($_GET['format'] ?? 'csv')));

if (!$sessionId) {
    http_response_code(400);
    echo 'Session ID is required.';
    exit;
}

try {
    $summary = LiveClassroomAttendanceService::getAttendanceSummary($sessionId, $user);
} catch (Exception $e) {
    http_response_code(stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400);
    echo htmlspecialchars($e->getMessage());
    exit;
}

$sess = $summary['session'] ?? [];
$rows = $summary['students'] ?? [];

if ($format === 'csv') {
    $filename = 'live_classroom_attendance_session_' . $sessionId . '_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No', 'Register Number', 'Student Name', 'Entry Time', 'Exit Time', 'Eligible Duration (min)', 'Percentage (%)', 'GPS Status', 'Violations', 'Attendance', 'Remarks']);
    foreach ($rows as $idx => $r) {
        $schedMin = max(1, (int)($sess['scheduled_duration_minutes'] ?? 60));
        $eligMin = round(((int)($r['eligible_duration_seconds'] ?? 0)) / 60, 1);
        $pct = round(min(100, ($eligMin / $schedMin) * 100), 1);
        fputcsv($out, [
            $idx + 1,
            $r['register_number'] ?? '',
            $r['student_name'] ?? '',
            $r['entry_time'] ?? '-',
            $r['exit_time'] ?? '-',
            $eligMin,
            $pct . '%',
            $r['gps_status'] ?? 'NO_READING',
            (int)($r['violation_count'] ?? 0),
            $r['final_status'] ?? 'ABSENT',
            $r['remarks'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

// Printable PDF-ready HTML report
$counts = $summary['counts'] ?? [];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report - Session #<?= (int)$sessionId ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @media print { .no-print { display: none !important; } }
        body { font-family: system-ui, -apple-system, sans-serif; padding: 24px; color: #0f172a; }
    </style>
</head>
<body>
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-3">
        <div>
            <h3 class="fw-bold mb-1">EduSync Live Classroom Attendance Report</h3>
            <div class="text-muted small">
                Session #<?= (int)$sessionId ?> &bull; Date: <?= htmlspecialchars($sess['session_date'] ?? date('Y-m-d')) ?>
                &bull; Min Threshold: <?= (int)($sess['minimum_attendance_percentage'] ?? 75) ?>%
            </div>
        </div>
        <div class="no-print d-flex gap-2">
            <button class="btn btn-primary btn-sm" onclick="window.print()">Print / Save as PDF</button>
            <a class="btn btn-outline-secondary btn-sm" href="?session_id=<?= (int)$sessionId ?>&format=csv">Download CSV</a>
        </div>
    </div>

    <div class="row g-2 mb-4 text-center">
        <div class="col"><div class="border rounded p-2"><div class="small text-muted">Enrolled</div><div class="fw-bold fs-5"><?= (int)($counts['enrolled'] ?? 0) ?></div></div></div>
        <div class="col"><div class="border rounded p-2"><div class="small text-muted">Joined</div><div class="fw-bold fs-5"><?= (int)($counts['joined'] ?? 0) ?></div></div></div>
        <div class="col"><div class="border rounded p-2"><div class="small text-muted">Present</div><div class="fw-bold fs-5 text-success"><?= (int)($counts['present'] ?? 0) ?></div></div></div>
        <div class="col"><div class="border rounded p-2"><div class="small text-muted">Absent</div><div class="fw-bold fs-5 text-danger"><?= (int)($counts['absent'] ?? 0) ?></div></div></div>
        <div class="col"><div class="border rounded p-2"><div class="small text-muted">Pending Review</div><div class="fw-bold fs-5 text-warning"><?= (int)($counts['pending_review'] ?? 0) ?></div></div></div>
    </div>

    <table class="table table-bordered table-sm align-middle">
        <thead class="table-light">
            <tr>
                <th>No.</th>
                <th>Register Number</th>
                <th>Student Name</th>
                <th>Entry Time</th>
                <th>Exit Time</th>
                <th>Eligible Duration</th>
                <th>%</th>
                <th>GPS</th>
                <th>Attendance</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $idx => $r):
                $schedMin = max(1, (int)($sess['scheduled_duration_minutes'] ?? 60));
                $eligMin = round(((int)($r['eligible_duration_seconds'] ?? 0)) / 60, 1);
                $pct = round(min(100, ($eligMin / $schedMin) * 100), 1);
            ?>
            <tr>
                <td><?= $idx + 1 ?></td>
                <td><?= htmlspecialchars($r['register_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($r['student_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($r['entry_time'] ?? '-') ?></td>
                <td><?= htmlspecialchars($r['exit_time'] ?? '-') ?></td>
                <td><?= $eligMin ?> min</td>
                <td><?= $pct ?>%</td>
                <td><?= htmlspecialchars($r['gps_status'] ?? 'NO_READING') ?></td>
                <td class="fw-bold"><?= htmlspecialchars($r['final_status'] ?? 'ABSENT') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
