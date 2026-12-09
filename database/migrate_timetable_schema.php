<?php
/**
 * Migration: Enhance Timetable Schema & Create Auxiliary Tables
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting timetable schema migration...\n";

    // 1. Create timetable_periods table
    $db->exec("CREATE TABLE IF NOT EXISTS `timetable_periods` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `period_number` INT NOT NULL UNIQUE,
        `period_name` VARCHAR(50) NOT NULL,
        `start_time` TIME NOT NULL,
        `end_time` TIME NOT NULL,
        `is_break` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "✓ timetable_periods table checked/created.\n";

    // Seed default periods if empty
    $pCount = (int)$db->query("SELECT COUNT(*) FROM timetable_periods")->fetchColumn();
    if ($pCount === 0) {
        $db->exec("INSERT INTO `timetable_periods` (`period_number`, `period_name`, `start_time`, `end_time`, `is_break`) VALUES
            (1, 'Period 1', '08:30:00', '09:30:00', 0),
            (2, 'Period 2', '09:30:00', '10:30:00', 0),
            (3, 'Period 3', '10:45:00', '11:45:00', 0),
            (4, 'Period 4', '11:45:00', '12:45:00', 0),
            (5, 'Lunch Break', '12:45:00', '13:45:00', 1),
            (6, 'Period 5', '13:45:00', '14:45:00', 0),
            (7, 'Period 6', '14:45:00', '15:45:00', 0),
            (8, 'Period 7', '15:45:00', '16:45:00', 0)
        ");
        echo "✓ Seeded default timetable periods & lunch break.\n";
    }

    // 2. Enhance timetables table columns
    $cols = $db->query("DESCRIBE timetables")->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('academic_year_id', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `academic_year_id` INT NOT NULL DEFAULT 2 AFTER `id`");
        echo "✓ Added academic_year_id to timetables.\n";
    }
    if (!in_array('semester_id', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `semester_id` INT NOT NULL DEFAULT 5 AFTER `academic_year_id`");
        echo "✓ Added semester_id to timetables.\n";
    }
    if (!in_array('department_id', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `department_id` INT NOT NULL DEFAULT 1 AFTER `semester_id`");
        echo "✓ Added department_id to timetables.\n";
    }
    if (!in_array('period_number', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `period_number` INT NOT NULL DEFAULT 1 AFTER `day_of_week`");
        echo "✓ Added period_number to timetables.\n";
    }
    if (!in_array('status', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `status` ENUM('scheduled', 'cancelled', 'rescheduled', 'completed') NOT NULL DEFAULT 'scheduled' AFTER `end_time`");
        echo "✓ Added status to timetables.\n";
    }
    if (!in_array('created_by', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `created_by` INT NULL AFTER `status`");
        echo "✓ Added created_by to timetables.\n";
    }
    if (!in_array('updated_at', $cols)) {
        $db->exec("ALTER TABLE `timetables` ADD COLUMN `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
        echo "✓ Added updated_at to timetables.\n";
    }

    // Update existing timetables to match section attributes
    $db->exec("UPDATE timetables t
               JOIN sections s ON t.section_id = s.id
               SET t.department_id = s.department_id,
                   t.academic_year_id = s.academic_year_id,
                   t.semester_id = s.semester_id
               WHERE t.department_id IS NULL OR t.department_id = 1");

    // Assign period_number based on start_time
    $db->exec("UPDATE timetables SET period_number = 1 WHERE start_time <= '09:00:00'");
    $db->exec("UPDATE timetables SET period_number = 2 WHERE start_time > '09:00:00' AND start_time <= '10:30:00'");
    $db->exec("UPDATE timetables SET period_number = 3 WHERE start_time > '10:30:00' AND start_time <= '11:45:00'");
    $db->exec("UPDATE timetables SET period_number = 4 WHERE start_time > '11:45:00' AND start_time <= '13:00:00'");
    $db->exec("UPDATE timetables SET period_number = 6 WHERE start_time > '13:00:00' AND start_time <= '15:00:00'");
    $db->exec("UPDATE timetables SET period_number = 7 WHERE start_time > '15:00:00'");

    // Add indexes and foreign keys if not exist
    try {
        $db->exec("ALTER TABLE `timetables` ADD INDEX `idx_timetable_sec_day` (`section_id`, `day_of_week`)");
        $db->exec("ALTER TABLE `timetables` ADD INDEX `idx_timetable_fac_day` (`faculty_id`, `day_of_week`)");
        $db->exec("ALTER TABLE `timetables` ADD INDEX `idx_timetable_room_day` (`classroom_id`, `day_of_week`)");
        $db->exec("ALTER TABLE `timetables` ADD CONSTRAINT `fk_tt_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE RESTRICT");
        $db->exec("ALTER TABLE `timetables` ADD CONSTRAINT `fk_tt_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT");
        $db->exec("ALTER TABLE `timetables` ADD CONSTRAINT `fk_tt_department` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE RESTRICT");
    } catch (Exception $e) {
        // Index / constraint may already exist
    }

    // 3. Create timetable_changes table
    $db->exec("CREATE TABLE IF NOT EXISTS `timetable_changes` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `timetable_id` INT NOT NULL,
        `change_type` ENUM('created', 'updated', 'rescheduled', 'cancelled', 'classroom_changed', 'faculty_changed') NOT NULL,
        `description` VARCHAR(255) NOT NULL,
        `old_details` JSON NULL,
        `new_details` JSON NULL,
        `changed_by` INT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`timetable_id`),
        FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "✓ timetable_changes table checked/created.\n";

    // 4. Update attendance_sessions table
    $attCols = $db->query("DESCRIBE attendance_sessions")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('timetable_id', $attCols)) {
        $db->exec("ALTER TABLE `attendance_sessions` ADD COLUMN `timetable_id` INT NULL AFTER `session_code`");
        try {
            $db->exec("ALTER TABLE `attendance_sessions` ADD CONSTRAINT `fk_att_timetable` FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE SET NULL");
        } catch (Exception $e) {}
        echo "✓ Added timetable_id to attendance_sessions.\n";
    }

    // 5. Update presentation_sessions table
    $presCols = $db->query("DESCRIBE presentation_sessions")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('timetable_id', $presCols)) {
        $db->exec("ALTER TABLE `presentation_sessions` ADD COLUMN `timetable_id` INT NULL AFTER `session_code`");
        try {
            $db->exec("ALTER TABLE `presentation_sessions` ADD CONSTRAINT `fk_pres_timetable` FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE SET NULL");
        } catch (Exception $e) {}
        echo "✓ Added timetable_id to presentation_sessions.\n";
    }
    if (!in_array('classroom_id', $presCols)) {
        $db->exec("ALTER TABLE `presentation_sessions` ADD COLUMN `classroom_id` INT NULL AFTER `section_id`");
        try {
            $db->exec("ALTER TABLE `presentation_sessions` ADD CONSTRAINT `fk_pres_classroom` FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`) ON DELETE SET NULL");
        } catch (Exception $e) {}
        echo "✓ Added classroom_id to presentation_sessions.\n";
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
    exit(1);
}
