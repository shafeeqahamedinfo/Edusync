<?php
/**
 * Migration: Automated Live Classroom Attendance with GPS Location Verification
 * Creates/updates:
 *  - live_class_sessions
 *  - live_class_location_logs
 *  - live_class_participation (adds exited_at, eligible_duration_seconds, gps_verification_status, etc.)
 *  - attendance (adds live_class_id, timetable_id, unique index uq_att_live_student)
 *  - classrooms (ensures default coordinates/radius/accuracy exist)
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Live Classroom GPS Attendance Migration...\n";

    // 1. Create live_class_sessions
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_sessions` (
            `id` INT PRIMARY KEY,
            `live_session_uid` VARCHAR(40) NOT NULL,
            `staff_id` INT NOT NULL,
            `program_id` INT NULL,
            `academic_year_id` INT NULL,
            `semester_id` INT NULL,
            `section_id` INT NOT NULL,
            `subject_id` INT NOT NULL,
            `classroom_id` INT NULL,
            `timetable_id` INT NULL,
            `timetable_period` INT NULL,
            `attendance_session_id` INT NULL,
            `session_date` DATE NOT NULL,
            `scheduled_start_time` TIME NULL,
            `scheduled_end_time` TIME NULL,
            `scheduled_duration_minutes` INT UNSIGNED NOT NULL DEFAULT 60,
            `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `ended_at` DATETIME NULL,
            `session_status` ENUM('LIVE','PAUSED','ENDED') NOT NULL DEFAULT 'LIVE',
            `latitude` DECIMAL(10,8) NULL,
            `longitude` DECIMAL(11,8) NULL,
            `allowed_radius` INT UNSIGNED NOT NULL DEFAULT 50,
            `max_gps_accuracy` INT UNSIGNED NOT NULL DEFAULT 100,
            `minimum_attendance_percentage` TINYINT UNSIGNED NOT NULL DEFAULT 75,
            `location_check_interval_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
            `attendance_auto_generated` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_lcs_uid` (`live_session_uid`),
            INDEX `idx_lcs_staff_date` (`staff_id`, `session_date`),
            INDEX `idx_lcs_subject_sec` (`subject_id`, `section_id`),
            CONSTRAINT `fk_lcs_pres_session` FOREIGN KEY (`id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcs_staff` FOREIGN KEY (`staff_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcs_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcs_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcs_classroom` FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_lcs_timetable` FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "  + Table live_class_sessions ready\n";

    // 2. Extend live_class_participation with duration & GPS status
    $lcpCols = array_column($db->query("SHOW COLUMNS FROM live_class_participation")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $addLcp = [
        'exited_at'                => "ALTER TABLE live_class_participation ADD COLUMN exited_at DATETIME NULL AFTER ended_at",
        'eligible_duration_seconds'=> "ALTER TABLE live_class_participation ADD COLUMN eligible_duration_seconds INT UNSIGNED NOT NULL DEFAULT 0 AFTER total_exit_count",
        'gps_verification_status'  => "ALTER TABLE live_class_participation ADD COLUMN gps_verification_status ENUM('PENDING','LOCATION_VERIFIED','LOCATION_FAILED','LOCATION_NOT_GRANTED','LOCATION_UNAVAILABLE','ACCURACY_TOO_LOW') NOT NULL DEFAULT 'PENDING' AFTER eligible_duration_seconds",
        'last_gps_verified_at'     => "ALTER TABLE live_class_participation ADD COLUMN last_gps_verified_at DATETIME NULL AFTER gps_verification_status",
        'last_distance_meters'     => "ALTER TABLE live_class_participation ADD COLUMN last_distance_meters DECIMAL(10,2) NULL AFTER last_gps_verified_at",
        'last_gps_accuracy'        => "ALTER TABLE live_class_participation ADD COLUMN last_gps_accuracy DECIMAL(8,2) NULL AFTER last_distance_meters",
        'gps_fail_count'           => "ALTER TABLE live_class_participation ADD COLUMN gps_fail_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_gps_accuracy",
        'attendance_result'        => "ALTER TABLE live_class_participation ADD COLUMN attendance_result ENUM('PENDING','PRESENT','ABSENT','PENDING_REVIEW') NOT NULL DEFAULT 'PENDING' AFTER gps_fail_count",
        'attendance_id'            => "ALTER TABLE live_class_participation ADD COLUMN attendance_id INT NULL AFTER attendance_result",
    ];
    foreach ($addLcp as $col => $sql) {
        if (!in_array($col, $lcpCols, true)) {
            $db->exec($sql);
            echo "  + Added live_class_participation.{$col}\n";
        }
    }

    // 3. Create live_class_location_logs
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_location_logs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `student_id` INT NOT NULL,
            `live_class_id` INT NOT NULL,
            `participation_id` INT NULL,
            `latitude` DECIMAL(10,8) NULL,
            `longitude` DECIMAL(11,8) NULL,
            `accuracy` DECIMAL(8,2) NULL,
            `distance_from_classroom` DECIMAL(10,2) NULL,
            `verification_status` ENUM('LOCATION_VERIFIED','LOCATION_FAILED','LOCATION_NOT_GRANTED','LOCATION_UNAVAILABLE','ACCURACY_TOO_LOW') NOT NULL,
            `check_type` ENUM('INITIAL','PERIODIC') NOT NULL DEFAULT 'INITIAL',
            `is_suspicious` TINYINT(1) NOT NULL DEFAULT 0,
            `device_type` VARCHAR(40) NULL,
            `notes` VARCHAR(255) NULL,
            `verified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_lcll_session_student` (`live_class_id`, `student_id`, `id`),
            INDEX `idx_lcll_part` (`participation_id`),
            CONSTRAINT `fk_lcll_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcll_session` FOREIGN KEY (`live_class_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcll_part` FOREIGN KEY (`participation_id`) REFERENCES `live_class_participation`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "  + Table live_class_location_logs ready\n";

    // 4. Extend attendance table to link live_class_id and timetable_id cleanly
    $attCols = array_column($db->query("SHOW COLUMNS FROM attendance")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('live_class_id', $attCols, true)) {
        $db->exec("ALTER TABLE attendance ADD COLUMN live_class_id INT NULL AFTER attendance_session_id");
        echo "  + Added attendance.live_class_id\n";
    }
    if (!in_array('timetable_id', $attCols, true)) {
        $db->exec("ALTER TABLE attendance ADD COLUMN timetable_id INT NULL AFTER live_class_id");
        echo "  + Added attendance.timetable_id\n";
    }
    $attIdx = array_column($db->query("SHOW INDEX FROM attendance")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
    if (!in_array('uq_att_live_student', $attIdx, true)) {
        $db->exec("ALTER TABLE attendance ADD UNIQUE KEY uq_att_live_student (live_class_id, student_id)");
        echo "  + Added attendance.uq_att_live_student unique constraint\n";
    }

    // 5. Ensure system_settings defaults for HOD configurable GPS attendance policy
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_attendance_policy` (
            `id` INT PRIMARY KEY DEFAULT 1,
            `default_allowed_radius` INT UNSIGNED NOT NULL DEFAULT 50,
            `default_min_attendance_pct` TINYINT UNSIGNED NOT NULL DEFAULT 75,
            `default_max_gps_accuracy` INT UNSIGNED NOT NULL DEFAULT 100,
            `default_location_interval_sec` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
            `updated_by` INT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $db->exec("INSERT IGNORE INTO live_class_attendance_policy (id, default_allowed_radius, default_min_attendance_pct, default_max_gps_accuracy, default_location_interval_sec) VALUES (1, 50, 75, 100, 60)");
    echo "  + Table live_class_attendance_policy ready\n";

    echo "Migration completed successfully.\n";
} catch (Throwable $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
