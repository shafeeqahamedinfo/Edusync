<?php
/**
 * Migration Script: Student Live Classroom Fullscreen Lock & Three-Strike Monitoring System
 * - Enhances `presentation_participants` with participation UID, violation_count,
 *   participation_status, exit_reason, ended_at, device/browser metadata, and updated_at.
 * - Enhances `presentation_sessions` with `student_slide_control_enabled`.
 * - Creates `live_class_violations` table with unique event_id deduplication and audit indexes.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Live Classroom Monitoring Migration...\n";

    // 1. Upgrade presentation_sessions
    $sCols = array_column($db->query("SHOW COLUMNS FROM presentation_sessions")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('student_slide_control_enabled', $sCols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN student_slide_control_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER anonymous_questions_enabled");
        echo "  + Added presentation_sessions.student_slide_control_enabled\n";
    }

    // 2. Upgrade presentation_participants
    $pCols = array_column($db->query("SHOW COLUMNS FROM presentation_participants")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!in_array('participation_uid', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN participation_uid VARCHAR(64) NULL AFTER id");
        $db->exec("CREATE UNIQUE INDEX uq_participation_uid ON presentation_participants (participation_uid)");
        echo "  + Added presentation_participants.participation_uid\n";
    }
    if (!in_array('violation_count', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN violation_count TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER connection_status");
        echo "  + Added presentation_participants.violation_count\n";
    }
    if (!in_array('participation_status', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN participation_status ENUM('ACTIVE','ENDED') NOT NULL DEFAULT 'ACTIVE' AFTER violation_count");
        echo "  + Added presentation_participants.participation_status\n";
    }
    if (!in_array('exit_reason', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN exit_reason VARCHAR(64) NULL AFTER participation_status");
        echo "  + Added presentation_participants.exit_reason\n";
    }
    if (!in_array('ended_at', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN ended_at DATETIME NULL AFTER left_at");
        echo "  + Added presentation_participants.ended_at\n";
    }
    if (!in_array('device_type', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN device_type VARCHAR(40) NULL AFTER exit_reason");
        echo "  + Added presentation_participants.device_type\n";
    }
    if (!in_array('browser_name', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN browser_name VARCHAR(60) NULL AFTER device_type");
        echo "  + Added presentation_participants.browser_name\n";
    }
    if (!in_array('fullscreen_supported', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN fullscreen_supported TINYINT(1) NOT NULL DEFAULT 1 AFTER browser_name");
        echo "  + Added presentation_participants.fullscreen_supported\n";
    }
    if (!in_array('fullscreen_active', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN fullscreen_active TINYINT(1) NOT NULL DEFAULT 0 AFTER fullscreen_supported");
        echo "  + Added presentation_participants.fullscreen_active\n";
    }
    if (!in_array('updated_at', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
        echo "  + Added presentation_participants.updated_at\n";
    }

    // Backfill participation_uid and participation_status for existing rows
    $rows = $db->query("SELECT id, session_id, student_id, status, left_at FROM presentation_participants WHERE participation_uid IS NULL")->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($rows)) {
        $upd = $db->prepare("UPDATE presentation_participants SET participation_uid = ?, participation_status = ?, ended_at = COALESCE(ended_at, left_at) WHERE id = ?");
        foreach ($rows as $r) {
            $uid = sprintf('PART-%d-%d-%s', $r['session_id'], $r['student_id'], bin2hex(random_bytes(4)));
            $pStatus = ($r['status'] === 'active') ? 'ACTIVE' : 'ENDED';
            $upd->execute([$uid, $pStatus, $r['id']]);
        }
        echo "  + Backfilled " . count($rows) . " existing participation rows\n";
    }

    // 3. Create live_class_violations table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_violations` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `participation_id` INT NOT NULL,
            `student_id` INT NOT NULL,
            `live_class_id` INT NOT NULL,
            `violation_type` ENUM('FULLSCREEN_EXIT','TAB_SWITCH','PAGE_HIDDEN','WINDOW_BLUR','NAVIGATION_AWAY') NOT NULL,
            `violation_count` TINYINT UNSIGNED NOT NULL,
            `event_id` VARCHAR(100) NOT NULL,
            `device_type` VARCHAR(40) NULL,
            `browser_name` VARCHAR(60) NULL,
            `details` VARCHAR(255) NULL,
            `violation_time` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_live_class_event_id` (`event_id`),
            INDEX `idx_lcv_session_student` (`live_class_id`, `student_id`),
            INDEX `idx_lcv_participation` (`participation_id`),
            INDEX `idx_lcv_time` (`violation_time`),
            CONSTRAINT `fk_lcv_participation` FOREIGN KEY (`participation_id`) REFERENCES `presentation_participants`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcv_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcv_session` FOREIGN KEY (`live_class_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "  + Table live_class_violations ready\n";

    echo "SUCCESS: Live Classroom Monitoring migration completed.\n";
} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
