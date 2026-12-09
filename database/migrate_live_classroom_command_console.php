<?php
/**
 * Migration: Live Classroom Command Console & Timetable Class Sessions
 * - Creates `timetable_class_sessions` to track PHYSICAL vs LIVE_CLASSROOM per timetable period & date
 * - Adds workflow_status, pin_regenerated_at, cancelled_at, cancel_reason to `live_class_sessions`
 */
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();

// 1. Create timetable_class_sessions
$db->exec("
    CREATE TABLE IF NOT EXISTS timetable_class_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        timetable_id INT NOT NULL,
        session_date DATE NOT NULL,
        class_type ENUM('PHYSICAL', 'LIVE_CLASSROOM') NOT NULL,
        staff_id INT NOT NULL,
        classroom_id INT NULL,
        live_class_session_id INT NULL,
        attendance_session_id INT NULL,
        session_status ENUM(
            'CREATED',
            'READY',
            'ACTIVE',
            'PAUSED',
            'ENDED',
            'ATTENDANCE_PENDING',
            'ATTENDANCE_FINALIZED',
            'CANCELLED'
        ) NOT NULL DEFAULT 'CREATED',
        scheduled_start TIME NULL,
        scheduled_end TIME NULL,
        actual_start DATETIME NULL,
        actual_end DATETIME NULL,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_tcs_timetable_date (timetable_id, session_date),
        INDEX idx_tcs_staff_date (staff_id, session_date),
        INDEX idx_tcs_live_session (live_class_session_id),
        INDEX idx_tcs_att_session (attendance_session_id),
        INDEX idx_tcs_status (session_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 2. Extend live_class_sessions with workflow_status and lifecycle timestamps
$cols = $db->query("SHOW COLUMNS FROM live_class_sessions")->fetchAll(PDO::FETCH_COLUMN);

if (!in_array('workflow_status', $cols, true)) {
    $db->exec("
        ALTER TABLE live_class_sessions
        ADD COLUMN workflow_status ENUM(
            'CREATED',
            'READY',
            'ACTIVE',
            'PAUSED',
            'ENDED',
            'ATTENDANCE_PENDING',
            'ATTENDANCE_FINALIZED',
            'CANCELLED'
        ) NOT NULL DEFAULT 'ACTIVE' AFTER session_status
    ");
    $db->exec("
        UPDATE live_class_sessions
        SET workflow_status = CASE
            WHEN attendance_auto_generated = 1 THEN 'ATTENDANCE_FINALIZED'
            WHEN session_status = 'ENDED' THEN 'ENDED'
            WHEN session_status = 'PAUSED' THEN 'PAUSED'
            ELSE 'ACTIVE'
        END
    ");
}

if (!in_array('pin_regenerated_at', $cols, true)) {
    $db->exec("ALTER TABLE live_class_sessions ADD COLUMN pin_regenerated_at DATETIME NULL AFTER started_at");
}

if (!in_array('cancelled_at', $cols, true)) {
    $db->exec("ALTER TABLE live_class_sessions ADD COLUMN cancelled_at DATETIME NULL AFTER ended_at");
}

if (!in_array('cancel_reason', $cols, true)) {
    $db->exec("ALTER TABLE live_class_sessions ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER cancelled_at");
}

// 3. Ensure presentation_files has a nullable-safe or default presentation support
// Check if presentation_sessions.presentation_id can be NULL or if we should allow NULL
$psCols = $db->query("SHOW COLUMNS FROM presentation_sessions WHERE Field = 'presentation_id'")->fetch(PDO::FETCH_ASSOC);
if ($psCols && strtoupper($psCols['Null']) === 'NO') {
    try {
        $db->exec("ALTER TABLE presentation_sessions MODIFY COLUMN presentation_id INT NULL");
    } catch (Throwable $e) {
        // Ignore if FK prevents it; service will handle placeholder/optional deck
    }
}

echo "Migration complete: timetable_class_sessions & live_class_sessions updated.\n";
