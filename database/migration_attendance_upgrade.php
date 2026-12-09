<?php
/**
 * Migration Script: Complete Period-Wise Attendance & Reporting Upgrade
 * Ensures attendance_sessions, attendance, attendance_records, and audit tables
 * strictly comply with EduSync Timetable-Based Attendance requirements.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Period-Wise Attendance Upgrade Migration...\n";

    // 1. Update attendance_sessions table
    echo "1. Checking & updating attendance_sessions table...\n";

    // opened_by
    $col = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'opened_by'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN opened_by INT NULL AFTER attendance_method");
        $db->exec("UPDATE attendance_sessions SET opened_by = COALESCE(created_by, faculty_id) WHERE opened_by IS NULL");
        echo "   + Added opened_by column\n";
    }

    // opened_at
    $col = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'opened_at'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN opened_at DATETIME NULL AFTER opened_by");
        $db->exec("UPDATE attendance_sessions SET opened_at = started_at WHERE opened_at IS NULL AND started_at IS NOT NULL");
        echo "   + Added opened_at column\n";
    }

    // closed_at
    $col = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'closed_at'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN closed_at DATETIME NULL AFTER ended_at");
        $db->exec("UPDATE attendance_sessions SET closed_at = ended_at WHERE closed_at IS NULL AND ended_at IS NOT NULL");
        echo "   + Added closed_at column\n";
    }

    // session_date
    $col = $db->query("SHOW COLUMNS FROM attendance_sessions LIKE 'session_date'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance_sessions ADD COLUMN session_date DATE NULL AFTER timetable_id");
        $db->exec("UPDATE attendance_sessions SET session_date = DATE(COALESCE(started_at, created_at, NOW())) WHERE session_date IS NULL");
        $db->exec("ALTER TABLE attendance_sessions MODIFY COLUMN session_date DATE NOT NULL");
        echo "   + Added session_date column\n";
    }

    // Ensure UNIQUE KEY uq_session_timetable_date (timetable_id, session_date)
    $idx = $db->query("SHOW INDEX FROM attendance_sessions WHERE Key_name = 'uq_session_timetable_date'")->fetch();
    if (!$idx) {
        $db->exec("ALTER TABLE attendance_sessions ADD UNIQUE KEY uq_session_timetable_date (timetable_id, session_date)");
        echo "   + Added UNIQUE KEY uq_session_timetable_date\n";
    }

    // 2. Update attendance table
    echo "2. Checking & updating attendance table...\n";

    // attendance_session_id
    $col = $db->query("SHOW COLUMNS FROM attendance LIKE 'attendance_session_id'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance ADD COLUMN attendance_session_id INT NULL AFTER id");
        echo "   + Added attendance_session_id column\n";
    }
    // Populate attendance_session_id from session_id if empty
    $db->exec("UPDATE attendance SET attendance_session_id = session_id WHERE attendance_session_id IS NULL AND session_id IS NOT NULL");

    // marked_by
    $col = $db->query("SHOW COLUMNS FROM attendance LIKE 'marked_by'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance ADD COLUMN marked_by INT NULL AFTER marked_at");
        echo "   + Added marked_by column\n";
    }

    // remarks
    $col = $db->query("SHOW COLUMNS FROM attendance LIKE 'remarks'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance ADD COLUMN remarks VARCHAR(255) NULL AFTER marked_by");
        echo "   + Added remarks column\n";
    }

    // updated_at
    $col = $db->query("SHOW COLUMNS FROM attendance LIKE 'updated_at'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE attendance ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
        echo "   + Added updated_at column\n";
    }

    // Ensure status & attendance_status allow 'Present', 'Absent', 'Late', 'Excused'
    $db->exec("ALTER TABLE attendance MODIFY COLUMN attendance_status ENUM('Present', 'Absent', 'Late', 'Excused') DEFAULT 'Present'");
    $db->exec("ALTER TABLE attendance MODIFY COLUMN status VARCHAR(20) DEFAULT 'Present'");

    // Add unique constraint on attendance (attendance_session_id, student_id) if not present
    $idx = $db->query("SHOW INDEX FROM attendance WHERE Key_name = 'uq_att_session_student'")->fetch();
    if (!$idx) {
        // Also ensure no duplicate (session_id, student_id)
        $db->exec("ALTER TABLE attendance ADD UNIQUE KEY uq_att_session_student (attendance_session_id, student_id)");
        echo "   + Added UNIQUE KEY uq_att_session_student (attendance_session_id, student_id)\n";
    }

    // 3. Create or Replace compatibility view attendance_records
    echo "3. Updating attendance_records view...\n";
    $db->exec("CREATE OR REPLACE VIEW attendance_records AS
        SELECT 
            a.id,
            COALESCE(a.attendance_session_id, a.session_id) AS attendance_session_id,
            a.session_id,
            a.student_id,
            a.status,
            a.attendance_status,
            a.marked_by,
            a.marked_at,
            a.remarks,
            a.attendance_method,
            a.verification_method,
            a.updated_at,
            a.created_at
        FROM attendance a");
    echo "   + Updated attendance_records view\n";

    // 4. Create attendance_corrections table for audit trail
    echo "4. Creating attendance_corrections audit table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS attendance_corrections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        student_id INT NOT NULL,
        changed_by_user_id INT NOT NULL,
        old_status VARCHAR(20) NOT NULL,
        new_status VARCHAR(20) NOT NULL,
        reason TEXT NOT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_session (session_id),
        INDEX idx_student (student_id),
        INDEX idx_user (changed_by_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "   + attendance_corrections table ready\n";

    // 5. Ensure system_settings has attendance calculation configurations
    echo "5. Verifying system_settings...\n";
    $settings = [
        ['attendance_threshold', '75', 'Minimum Required Attendance Percentage for Exam Hall Ticket Eligibility'],
        ['attendance_count_late_as_present', '1', 'Count Late attendance as Attended in percentage calculation (1=Yes, 0=No)'],
        ['attendance_exclude_excused', '1', 'Exclude Excused periods from eligible denominator (1=Yes, 0=No)']
    ];
    $insSetting = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, description) 
                               VALUES (?, ?, ?) 
                               ON DUPLICATE KEY UPDATE description = VALUES(description)");
    foreach ($settings as $s) {
        $insSetting->execute($s);
    }
    echo "   + Verified attendance system settings\n";

    echo "✓ Migration completed successfully!\n";

} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
