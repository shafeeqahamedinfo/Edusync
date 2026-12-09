<?php
/**
 * Migration: Student 15-Minute Login Lock & Mentor-Generated 4-Digit Unlock PIN
 */
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();

// 1. HOD-Configurable Login Lock Policy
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

// 2. Student Login Sessions
$db->exec("
    CREATE TABLE IF NOT EXISTS student_login_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        php_session_id VARCHAR(128) NULL,
        login_at DATETIME NOT NULL,
        logout_at DATETIME NULL,
        duration_seconds INT NULL,
        session_status ENUM('ACTIVE', 'COMPLETED_NORMAL', 'LOCKED_EARLY_LOGOUT', 'EXPIRED_OR_DISCONNECTED', 'ADMIN_FORCED') NOT NULL DEFAULT 'ACTIVE',
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sls_student_status (student_id, session_status),
        INDEX idx_sls_login_at (login_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 3. Student Login Locks
$db->exec("
    CREATE TABLE IF NOT EXISTS student_login_locks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL UNIQUE,
        lock_status ENUM('UNLOCKED', 'LOCKED_PENDING_MENTOR_PIN') NOT NULL DEFAULT 'UNLOCKED',
        lock_reason VARCHAR(255) NULL,
        last_login_at DATETIME NULL,
        early_logout_at DATETIME NULL,
        actual_duration_seconds INT NULL,
        locked_at DATETIME NULL,
        unlocked_at DATETIME NULL,
        unlock_request_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sll_status (lock_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 4. Student Unlock Requests
$db->exec("
    CREATE TABLE IF NOT EXISTS student_unlock_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        mentor_id INT NOT NULL,
        request_message TEXT NOT NULL,
        request_status ENUM('REQUESTED', 'VIEWED_BY_MENTOR', 'PIN_GENERATED', 'PIN_SENT', 'COMPLETED', 'EXPIRED', 'REJECTED') NOT NULL DEFAULT 'REQUESTED',
        rejection_reason VARCHAR(255) NULL,
        requested_at DATETIME NOT NULL,
        viewed_at DATETIME NULL,
        pin_generated_at DATETIME NULL,
        pin_sent_at DATETIME NULL,
        completed_at DATETIME NULL,
        rejected_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sur_student (student_id, request_status),
        INDEX idx_sur_mentor (mentor_id, request_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 5. Student Unlock PINs (hashed, single-use, max 5 attempts)
$db->exec("
    CREATE TABLE IF NOT EXISTS student_unlock_pins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unlock_request_id INT NOT NULL,
        student_id INT NOT NULL,
        mentor_id INT NOT NULL,
        pin_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        max_attempts INT NOT NULL DEFAULT 5,
        used_at DATETIME NULL,
        pin_status ENUM('ACTIVE', 'USED', 'EXPIRED', 'LOCKED_ATTEMPTS', 'REVOKED') NOT NULL DEFAULT 'ACTIVE',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sup_req (unlock_request_id, pin_status),
        INDEX idx_sup_student (student_id, pin_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 6. Private Mentor-Student Unlock Conversation Messages
$db->exec("
    CREATE TABLE IF NOT EXISTS student_unlock_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unlock_request_id INT NOT NULL,
        student_id INT NOT NULL,
        mentor_id INT NOT NULL,
        sender_role ENUM('Student', 'Faculty', 'Admin') NOT NULL,
        sender_user_id INT NOT NULL,
        message_text TEXT NOT NULL,
        is_pin_delivery TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sum_req (unlock_request_id),
        INDEX idx_sum_student (student_id, mentor_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 7. Audit Log
$db->exec("
    CREATE TABLE IF NOT EXISTS student_login_lock_audit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        action VARCHAR(80) NOT NULL,
        performed_by INT NULL,
        description TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_slla_student (student_id, created_at),
        INDEX idx_slla_action (action)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

echo "Migration complete: student login lock tables created.\n";
