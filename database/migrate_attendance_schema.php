<?php
/**
 * Migration Script: Align Geo-Fencing Attendance Tables with Specification
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Running attendance schema migration...\n";

    // 1. Update classrooms table
    $db->exec("
        ALTER TABLE `classrooms`
        ADD COLUMN IF NOT EXISTS `classroom_name` VARCHAR(100) NULL AFTER `id`,
        ADD COLUMN IF NOT EXISTS `building_name` VARCHAR(100) NULL AFTER `room_number`,
        ADD COLUMN IF NOT EXISTS `allowed_radius` INT NOT NULL DEFAULT 50 AFTER `longitude`,
        ADD COLUMN IF NOT EXISTS `max_gps_accuracy` INT NOT NULL DEFAULT 100 AFTER `allowed_radius`,
        ADD COLUMN IF NOT EXISTS `status` ENUM('active', 'inactive') DEFAULT 'active' AFTER `max_gps_accuracy`,
        ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;
    ");

    // Populate new columns from existing data if empty
    $db->exec("
        UPDATE `classrooms` 
        SET `classroom_name` = COALESCE(`classroom_name`, `room_number`),
            `building_name` = COALESCE(`building_name`, `building`),
            `allowed_radius` = COALESCE(`allowed_radius`, `allowed_radius_meters`, 50)
        WHERE `classroom_name` IS NULL OR `building_name` IS NULL;
    ");

    // Also ensure room_number, building, and allowed_radius_meters are synced if classroom_name is populated
    $db->exec("
        UPDATE `classrooms` 
        SET `room_number` = COALESCE(`room_number`, `classroom_name`),
            `building` = COALESCE(`building`, `building_name`),
            `allowed_radius_meters` = COALESCE(`allowed_radius_meters`, `allowed_radius`, 50)
        WHERE `room_number` IS NULL OR `building` IS NULL;
    ");

    echo "✓ classrooms table updated.\n";

    // 2. Update attendance_sessions table
    $db->exec("
        ALTER TABLE `attendance_sessions`
        ADD COLUMN IF NOT EXISTS `session_id` VARCHAR(50) NULL AFTER `id`,
        ADD COLUMN IF NOT EXISTS `attendance_method` ENUM('QR', 'PIN', 'QR_PIN') NOT NULL DEFAULT 'QR' AFTER `classroom_id`,
        ADD COLUMN IF NOT EXISTS `qr_token` VARCHAR(64) NULL AFTER `attendance_method`,
        ADD COLUMN IF NOT EXISTS `qr_expires_at` DATETIME NULL AFTER `qr_token`,
        ADD COLUMN IF NOT EXISTS `pin_code` VARCHAR(10) NULL AFTER `qr_expires_at`,
        ADD COLUMN IF NOT EXISTS `pin_expires_at` DATETIME NULL AFTER `pin_code`,
        ADD COLUMN IF NOT EXISTS `start_time` TIME NULL AFTER `expiration_seconds`,
        ADD COLUMN IF NOT EXISTS `end_time` TIME NULL AFTER `start_time`,
        ADD COLUMN IF NOT EXISTS `geo_latitude` DECIMAL(10, 8) NULL AFTER `end_time`,
        ADD COLUMN IF NOT EXISTS `geo_longitude` DECIMAL(11, 8) NULL AFTER `geo_latitude`,
        ADD COLUMN IF NOT EXISTS `geo_radius` INT NOT NULL DEFAULT 50 AFTER `geo_longitude`;
    ");

    $db->exec("
        UPDATE `attendance_sessions`
        SET `session_id` = COALESCE(`session_id`, `session_code`),
            `qr_token` = COALESCE(`qr_token`, `token`),
            `qr_expires_at` = COALESCE(`qr_expires_at`, `token_expires_at`),
            `start_time` = COALESCE(`start_time`, TIME(`started_at`)),
            `end_time` = COALESCE(`end_time`, TIME(`ended_at`))
        WHERE `session_id` IS NULL OR `qr_token` IS NULL;
    ");

    echo "✓ attendance_sessions table updated.\n";

    // 3. Update attendance table
    $db->exec("
        ALTER TABLE `attendance`
        ADD COLUMN IF NOT EXISTS `faculty_id` INT NULL AFTER `student_id`,
        ADD COLUMN IF NOT EXISTS `attendance_method` ENUM('QR', 'PIN', 'QR_PIN') NOT NULL DEFAULT 'QR' AFTER `faculty_id`,
        ADD COLUMN IF NOT EXISTS `classroom_id` INT NULL AFTER `subject_id`,
        ADD COLUMN IF NOT EXISTS `section_id` INT NOT NULL DEFAULT 1 AFTER `classroom_id`,
        ADD COLUMN IF NOT EXISTS `attendance_date` DATE NULL AFTER `section_id`,
        ADD COLUMN IF NOT EXISTS `attendance_time` TIME NULL AFTER `attendance_date`,
        ADD COLUMN IF NOT EXISTS `date` DATE NULL AFTER `attendance_time`,
        ADD COLUMN IF NOT EXISTS `time` TIME NULL AFTER `date`,
        ADD COLUMN IF NOT EXISTS `latitude` DECIMAL(10, 8) NULL AFTER `student_longitude`,
        ADD COLUMN IF NOT EXISTS `longitude` DECIMAL(11, 8) NULL AFTER `latitude`,
        ADD COLUMN IF NOT EXISTS `gps_accuracy` DECIMAL(8, 2) NOT NULL DEFAULT 8.00 AFTER `longitude`,
        ADD COLUMN IF NOT EXISTS `calculated_distance` DECIMAL(8, 2) NULL AFTER `gps_accuracy`,
        ADD COLUMN IF NOT EXISTS `distance_from_classroom` DECIMAL(8, 2) NULL AFTER `calculated_distance`,
        ADD COLUMN IF NOT EXISTS `allowed_radius` INT NOT NULL DEFAULT 50 AFTER `distance_from_classroom`,
        ADD COLUMN IF NOT EXISTS `qr_verified` ENUM('YES', 'NO', 'N/A') NOT NULL DEFAULT 'N/A' AFTER `allowed_radius`,
        ADD COLUMN IF NOT EXISTS `pin_verified` ENUM('YES', 'NO', 'N/A') NOT NULL DEFAULT 'N/A' AFTER `qr_verified`,
        ADD COLUMN IF NOT EXISTS `geo_verified` ENUM('YES', 'NO') NOT NULL DEFAULT 'YES' AFTER `pin_verified`,
        ADD COLUMN IF NOT EXISTS `validation_status` ENUM('verified', 'rejected', 'pending') DEFAULT 'verified' AFTER `geo_verified`,
        ADD COLUMN IF NOT EXISTS `attendance_status` ENUM('Present', 'Absent', 'Late') DEFAULT 'Present' AFTER `validation_status`;
    ");

    $db->exec("ALTER TABLE `attendance` MODIFY COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'PRESENT';");

    $db->exec("
        UPDATE `attendance`
        SET `latitude` = COALESCE(`latitude`, `student_latitude`),
            `longitude` = COALESCE(`longitude`, `student_longitude`),
            `calculated_distance` = COALESCE(`calculated_distance`, `distance_meters`),
            `distance_from_classroom` = COALESCE(`distance_from_classroom`, `calculated_distance`, `distance_meters`),
            `attendance_status` = COALESCE(`attendance_status`, `status`),
            `attendance_date` = COALESCE(`attendance_date`, `date`, DATE(`marked_at`)),
            `attendance_time` = COALESCE(`attendance_time`, `time`, TIME(`marked_at`)),
            `date` = COALESCE(`date`, `attendance_date`, DATE(`marked_at`)),
            `time` = COALESCE(`time`, `attendance_time`, TIME(`marked_at`)),
            `qr_verified` = CASE WHEN `qr_verified` = 'N/A' AND (`verification_method` LIKE '%QR%' OR `verification_method` IS NULL) THEN 'YES' ELSE `qr_verified` END,
            `pin_verified` = CASE WHEN `pin_verified` = 'N/A' AND `verification_method` LIKE '%PIN%' THEN 'YES' ELSE 'N/A' END,
            `geo_verified` = 'YES'
        WHERE `latitude` IS NULL OR `date` IS NULL OR `distance_from_classroom` IS NULL;
    ");

    echo "✓ attendance table updated.\n";

    // 4. Update attendance_attempts table
    $db->exec("
        ALTER TABLE `attendance_attempts`
        ADD COLUMN IF NOT EXISTS `attempt_method` ENUM('QR', 'PIN', 'QR_PIN') NULL DEFAULT 'QR' AFTER `session_id`,
        ADD COLUMN IF NOT EXISTS `pin_code_submitted` VARCHAR(10) NULL AFTER `attempt_method`,
        ADD COLUMN IF NOT EXISTS `gps_accuracy` DECIMAL(8, 2) NULL DEFAULT 8.00 AFTER `longitude`,
        ADD COLUMN IF NOT EXISTS `calculated_distance` DECIMAL(8, 2) NULL AFTER `gps_accuracy`,
        ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER `user_agent`;
    ");

    $db->exec("
        UPDATE `attendance_attempts`
        SET `calculated_distance` = COALESCE(`calculated_distance`, `distance_meters`),
            `created_at` = COALESCE(`created_at`, `attempted_at`)
        WHERE `calculated_distance` IS NULL AND `distance_meters` IS NOT NULL;
    ");

    echo "✓ attendance_attempts table updated.\n";
    echo "Migration completed successfully!\n";

} catch (Exception $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
    exit(1);
}
