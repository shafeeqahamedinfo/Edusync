<?php
/**
 * Migration Script: Staff-Controlled Student Entry, Exit Monitoring & Re-entry Approval
 * Creates:
 *  - `live_class_entry_requests`
 *  - `live_class_participation`
 * Upgrades:
 *  - `presentation_sessions` (configurable post-reentry violation policy)
 *  - `live_class_violations` (adds exit_time/return_time if missing, re-links participation_id FK to live_class_participation)
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Staff Entry & Re-entry Approval Migration...\n";

    // 1. Upgrade presentation_sessions with configurable post-reentry violation policy
    $psCols = array_column($db->query("SHOW COLUMNS FROM presentation_sessions")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('reentry_max_violations', $psCols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN reentry_max_violations TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER student_slide_control_enabled");
        echo "  + Added presentation_sessions.reentry_max_violations\n";
    }
    if (!in_array('allow_student_reentry', $psCols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN allow_student_reentry TINYINT(1) NOT NULL DEFAULT 1 AFTER reentry_max_violations");
        echo "  + Added presentation_sessions.allow_student_reentry\n";
    }

    // 2. Create live_class_entry_requests
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_entry_requests` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `student_id` INT NOT NULL,
            `live_class_id` INT NOT NULL,
            `request_type` ENUM('INITIAL_ENTRY','REENTRY') NOT NULL DEFAULT 'INITIAL_ENTRY',
            `request_status` ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
            `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `reviewed_by` INT NULL,
            `reviewed_at` DATETIME NULL,
            `rejection_reason` VARCHAR(255) NULL,
            `device_type` VARCHAR(40) NULL,
            `browser_name` VARCHAR(60) NULL,
            `fullscreen_supported` TINYINT(1) NOT NULL DEFAULT 1,
            INDEX `idx_lcer_session_status` (`live_class_id`, `request_status`),
            INDEX `idx_lcer_student_session` (`student_id`, `live_class_id`, `id`),
            CONSTRAINT `fk_lcer_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcer_session` FOREIGN KEY (`live_class_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_lcer_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "  + Table live_class_entry_requests ready\n";

    // 3. Create live_class_participation
    $db->exec("
        CREATE TABLE IF NOT EXISTS `live_class_participation` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `participation_uid` VARCHAR(64) NOT NULL,
            `student_id` INT NOT NULL,
            `live_class_id` INT NOT NULL,
            `entry_request_id` INT NULL,
            `period_number` INT NOT NULL DEFAULT 1,
            `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `ended_at` DATETIME NULL,
            `first_exit_time` DATETIME NULL,
            `second_exit_time` DATETIME NULL,
            `third_exit_time` DATETIME NULL,
            `last_activity_time` DATETIME NULL,
            `total_exit_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `violation_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `max_violations_limit` TINYINT UNSIGNED NOT NULL DEFAULT 3,
            `participation_status` ENUM('ACTIVE','REENTRY_APPROVAL_REQUIRED','BLOCKED','ENDED') NOT NULL DEFAULT 'ACTIVE',
            `exit_reason` VARCHAR(64) NULL,
            `approved_by` INT NULL,
            `approval_time` DATETIME NULL,
            `device_type` VARCHAR(40) NULL,
            `browser_name` VARCHAR(60) NULL,
            `fullscreen_supported` TINYINT(1) NOT NULL DEFAULT 1,
            `fullscreen_active` TINYINT(1) NOT NULL DEFAULT 0,
            `connection_status` VARCHAR(20) NOT NULL DEFAULT 'connected',
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_lcp_uid` (`participation_uid`),
            INDEX `idx_lcp_student_session` (`student_id`, `live_class_id`, `id`),
            INDEX `idx_lcp_status` (`live_class_id`, `participation_status`),
            CONSTRAINT `fk_live_part_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_live_part_session` FOREIGN KEY (`live_class_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_live_part_request` FOREIGN KEY (`entry_request_id`) REFERENCES `live_class_entry_requests`(`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_live_part_approver` FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "  + Table live_class_participation ready\n";

    // 4. Backfill live_class_participation from existing presentation_participants (preserving IDs!)
    $existingLcpCount = (int)$db->query("SELECT COUNT(*) FROM live_class_participation")->fetchColumn();
    if ($existingLcpCount === 0) {
        $ppRows = $db->query("SELECT * FROM presentation_participants ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($ppRows)) {
            $insLcp = $db->prepare("
                INSERT INTO live_class_participation
                (id, participation_uid, student_id, live_class_id, period_number, joined_at, ended_at,
                 first_exit_time, second_exit_time, third_exit_time, last_activity_time, total_exit_count,
                 violation_count, max_violations_limit, participation_status, exit_reason,
                 device_type, browser_name, fullscreen_supported, fullscreen_active, connection_status)
                VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 3, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($ppRows as $pp) {
                $pid = (int)$pp['id'];
                $uid = $pp['participation_uid'] ?: sprintf('PART-%d-%d-%s', $pp['session_id'], $pp['student_id'], bin2hex(random_bytes(4)));

                $vStmt = $db->prepare("SELECT violation_count, violation_time FROM live_class_violations WHERE participation_id = ? ORDER BY violation_count ASC, id ASC");
                $vStmt->execute([$pid]);
                $vRows = $vStmt->fetchAll(PDO::FETCH_ASSOC);

                $t1 = $vRows[0]['violation_time'] ?? null;
                $t2 = $vRows[1]['violation_time'] ?? null;
                $t3 = $vRows[2]['violation_time'] ?? null;
                $vTotal = count($vRows);
                $vCount = (int)($pp['violation_count'] ?? $vTotal);
                $lastAct = $pp['last_ping'] ?? ($vRows ? end($vRows)['violation_time'] : $pp['joined_at']);

                $pStatus = ($pp['participation_status'] === 'ENDED')
                    ? (($pp['exit_reason'] === 'MAX_VIOLATIONS') ? 'REENTRY_APPROVAL_REQUIRED' : 'ENDED')
                    : 'ACTIVE';

                $insLcp->execute([
                    $pid,
                    $uid,
                    (int)$pp['student_id'],
                    (int)$pp['session_id'],
                    $pp['joined_at'],
                    $pp['ended_at'] ?: $pp['left_at'],
                    $t1,
                    $t2,
                    $t3,
                    $lastAct,
                    $vTotal,
                    $vCount,
                    $pStatus,
                    $pp['exit_reason'],
                    $pp['device_type'],
                    $pp['browser_name'],
                    (int)($pp['fullscreen_supported'] ?? 1),
                    (int)($pp['fullscreen_active'] ?? 0),
                    $pp['connection_status'] ?: 'disconnected',
                ]);
            }
            echo "  + Backfilled " . count($ppRows) . " rows into live_class_participation\n";
        }
    }

    // 5. Ensure live_class_violations has exit_time, return_time and FK points to live_class_participation(id)
    $lcvCols = array_column($db->query("SHOW COLUMNS FROM live_class_violations")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('exit_time', $lcvCols)) {
        $db->exec("ALTER TABLE live_class_violations ADD COLUMN exit_time DATETIME NULL AFTER event_id");
        echo "  + Added live_class_violations.exit_time\n";
    }
    if (!in_array('return_time', $lcvCols)) {
        $db->exec("ALTER TABLE live_class_violations ADD COLUMN return_time DATETIME NULL AFTER exit_time");
        echo "  + Added live_class_violations.return_time\n";
    }

    // Re-point fk_lcv_participation to live_class_participation(id)
    $fkRow = $db->query("
        SELECT REFERENCED_TABLE_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'live_class_violations'
          AND CONSTRAINT_NAME = 'fk_lcv_participation'
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);

    if ($fkRow && $fkRow['REFERENCED_TABLE_NAME'] !== 'live_class_participation') {
        $db->exec("ALTER TABLE live_class_violations DROP FOREIGN KEY fk_lcv_participation");
        $db->exec("ALTER TABLE live_class_violations ADD CONSTRAINT fk_lcv_participation FOREIGN KEY (`participation_id`) REFERENCES `live_class_participation`(`id`) ON DELETE CASCADE");
        echo "  + Re-linked fk_lcv_participation -> live_class_participation(id)\n";
    }

    echo "SUCCESS: Staff Entry & Re-entry Approval Migration completed.\n";
} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
