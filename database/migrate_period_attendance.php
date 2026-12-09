<?php
/**
 * Migration Script: Period-Wise Attendance Integration
 * Aligns attendance_sessions and attendance/attendance_records with timetable period attendance requirements.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Period-Wise Attendance Database Migration...\n";

    // 1. Update attendance_sessions
    echo "1. Updating attendance_sessions table...\n";

    // session_date
    $colCheck = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'session_date'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN session_date DATE NULL AFTER timetable_id");
        $db->exec("UPDATE attendance_sessions SET session_date = DATE(COALESCE(started_at, created_at, NOW())) WHERE session_date IS NULL");
        $db->exec("ALTER TABLE attendance_sessions MODIFY COLUMN session_date DATE NOT NULL");
        echo "   + Added session_date column\n";
    }

    // closed_at
    $colCheck = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'closed_at'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN closed_at DATETIME NULL AFTER ended_at");
        $db->exec("UPDATE attendance_sessions SET closed_at = ended_at WHERE closed_at IS NULL AND ended_at IS NOT NULL");
        echo "   + Added closed_at column\n";
    }

    // created_by
    $colCheck = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'created_by'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN created_by INT NULL AFTER attendance_method");
        echo "   + Added created_by column\n";
    }

    // Modify status and attendance_method to varchar to flexibly support 'scheduled', 'active', 'closed', 'completed', 'cancelled' and 'MANUAL'
    $db->exec("ALTER TABLE attendance_sessions MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'scheduled'");
    $db->exec("ALTER TABLE attendance_sessions MODIFY COLUMN attendance_method VARCHAR(20) NOT NULL DEFAULT 'QR'");
    echo "   + Updated status and attendance_method column types\n";

    // Add unique constraint on (timetable_id, session_date)
    $idxCheck = $db->query("SHOW INDEX FROM attendance_sessions WHERE Key_name = 'uq_session_timetable_date'")->fetch();
    if (!$idxCheck) {
        // Clean up any hypothetical duplicates first if any exist
        $db->exec("ALTER TABLE attendance_sessions ADD UNIQUE KEY uq_session_timetable_date (timetable_id, session_date)");
        echo "   + Added UNIQUE KEY uq_session_timetable_date (timetable_id, session_date)\n";
    }

    // 2. Update attendance table
    echo "2. Updating attendance table...\n";

    // attendance_session_id
    $colCheck = $db->query("SHOW COLUMNS FROM attendance LIKE 'attendance_session_id'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance ADD COLUMN attendance_session_id INT NULL AFTER id");
        $db->exec("UPDATE attendance SET attendance_session_id = session_id WHERE attendance_session_id IS NULL");
        echo "   + Added attendance_session_id column\n";
    }

    // marked_by
    $colCheck = $db->query("SHOW COLUMNS FROM attendance LIKE 'marked_by'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance ADD COLUMN marked_by INT NULL AFTER marked_at");
        echo "   + Added marked_by column\n";
    }

    // remarks
    $colCheck = $db->query("SHOW COLUMNS FROM attendance LIKE 'remarks'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE attendance ADD COLUMN remarks VARCHAR(255) NULL AFTER marked_by");
        echo "   + Added remarks column\n";
    }

    // Adjust attendance_status to support Present, Absent, Late, Excused
    $db->exec("ALTER TABLE attendance MODIFY COLUMN attendance_status ENUM('Present', 'Absent', 'Late', 'Excused') DEFAULT 'Present'");
    $db->exec("ALTER TABLE attendance MODIFY COLUMN status VARCHAR(20) DEFAULT 'Present'");
    echo "   + Updated attendance_status & status ENUM in attendance table\n";

    // 3. Create or Replace View attendance_records
    echo "3. Creating attendance_records view...\n";
    $db->exec("CREATE OR REPLACE VIEW attendance_records AS
        SELECT 
            id,
            COALESCE(attendance_session_id, session_id) AS attendance_session_id,
            session_id,
            student_id,
            status,
            attendance_status,
            marked_at,
            marked_by,
            remarks,
            attendance_method,
            verification_method,
            created_at
        FROM attendance");
    echo "   + Created attendance_records compatibility view\n";

    echo "✓ Period-Wise Attendance Database Migration Completed Successfully!\n";

} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
