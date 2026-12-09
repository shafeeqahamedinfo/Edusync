<?php
/**
 * Migration: 15-Minute Student Login Exit Restriction with Mentor PIN Approval
 */
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();

// 1. Ensure settings table exists (reuse student_login_lock_settings)
$db->exec("
    CREATE TABLE IF NOT EXISTS student_login_lock_settings (
        id INT PRIMARY KEY DEFAULT 1,
        is_enabled TINYINT(1) NOT NULL DEFAULT 1,
        min_login_minutes INT NOT NULL DEFAULT 15,
        pin_expiry_minutes INT NOT NULL DEFAULT 10,
        max_pin_attempts INT NOT NULL DEFAULT 5,
        request_cooldown_seconds INT NOT NULL DEFAULT 60,
        updated_by INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
$db->exec("INSERT IGNORE INTO student_login_lock_settings (id, is_enabled, min_login_minutes, pin_expiry_minutes, max_pin_attempts, request_cooldown_seconds) VALUES (1, 1, 15, 10, 5, 60)");

// Clear any prior post-logout locks since this is now an exit restriction
$db->exec("UPDATE student_login_locks SET lock_status = 'UNLOCKED' WHERE lock_status = 'LOCKED_PENDING_MENTOR_PIN'");

// 2. Extend student_login_sessions with minimum_duration_seconds, actual_duration_seconds, exit_method
$slsCols = $db->query("SHOW COLUMNS FROM student_login_sessions")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('minimum_duration_seconds', $slsCols, true)) {
    $db->exec("ALTER TABLE student_login_sessions ADD COLUMN minimum_duration_seconds INT NOT NULL DEFAULT 900 AFTER duration_seconds");
}
if (!in_array('actual_duration_seconds', $slsCols, true)) {
    $db->exec("ALTER TABLE student_login_sessions ADD COLUMN actual_duration_seconds INT NULL AFTER minimum_duration_seconds");
}
if (!in_array('exit_method', $slsCols, true)) {
    $db->exec("ALTER TABLE student_login_sessions ADD COLUMN exit_method VARCHAR(40) NULL AFTER session_status");
}

// 3. student_early_exit_requests
$db->exec("
    CREATE TABLE IF NOT EXISTS student_early_exit_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        login_session_id INT NOT NULL,
        mentor_id INT NOT NULL,
        request_message TEXT NOT NULL,
        request_status ENUM('REQUESTED', 'VIEWED', 'PIN_GENERATED', 'PIN_SENT', 'COMPLETED', 'EXPIRED', 'REJECTED') NOT NULL DEFAULT 'REQUESTED',
        rejection_reason VARCHAR(255) NULL,
        requested_at DATETIME NOT NULL,
        viewed_at DATETIME NULL,
        pin_sent_at DATETIME NULL,
        completed_at DATETIME NULL,
        rejected_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_seer_student (student_id, login_session_id),
        INDEX idx_seer_mentor (mentor_id, request_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 4. student_early_exit_pins
$db->exec("
    CREATE TABLE IF NOT EXISTS student_early_exit_pins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        student_id INT NOT NULL,
        login_session_id INT NOT NULL,
        mentor_id INT NOT NULL,
        pin_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        max_attempts INT NOT NULL DEFAULT 5,
        used_at DATETIME NULL,
        pin_status ENUM('ACTIVE', 'USED', 'EXPIRED', 'LOCKED_ATTEMPTS', 'REVOKED') NOT NULL DEFAULT 'ACTIVE',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_seep_req (request_id, pin_status),
        INDEX idx_seep_student_sess (student_id, login_session_id, pin_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 5. student_early_exit_messages (private mentor-student conversation for early exit)
$db->exec("
    CREATE TABLE IF NOT EXISTS student_early_exit_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        student_id INT NOT NULL,
        mentor_id INT NOT NULL,
        sender_role ENUM('Student', 'Faculty', 'Admin') NOT NULL,
        sender_user_id INT NOT NULL,
        message_text TEXT NOT NULL,
        is_pin_delivery TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_seem_req (request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 6. student_early_exit_audit
$db->exec("
    CREATE TABLE IF NOT EXISTS student_early_exit_audit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        login_session_id INT NULL,
        action VARCHAR(80) NOT NULL,
        performed_by INT NULL,
        reason TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_seea_student (student_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

echo "Migration complete: early exit restriction tables created.\n";
