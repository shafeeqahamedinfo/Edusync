<?php
/**
 * Database Migration: Classroom Booking System
 * Adds classroom specifications, classroom_bookings table,
 * classroom_booking_audit table, and presentation_sessions.booking_id
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Running Classroom Booking System Migration...\n";

    // 1. Add columns to classrooms if not exists
    $cols = $db->query("SHOW COLUMNS FROM classrooms")->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('floor', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN floor VARCHAR(50) DEFAULT '1st Floor' AFTER building_name");
        echo "- Added 'floor' column to classrooms\n";
    }
    if (!in_array('capacity', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN capacity INT(11) NOT NULL DEFAULT 60 AFTER floor");
        echo "- Added 'capacity' column to classrooms\n";
    }
    if (!in_array('has_projector', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN has_projector TINYINT(1) NOT NULL DEFAULT 1 AFTER capacity");
        echo "- Added 'has_projector' column to classrooms\n";
    }
    if (!in_array('has_smart_board', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN has_smart_board TINYINT(1) NOT NULL DEFAULT 1 AFTER has_projector");
        echo "- Added 'has_smart_board' column to classrooms\n";
    }
    if (!in_array('has_ac', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN has_ac TINYINT(1) NOT NULL DEFAULT 1 AFTER has_smart_board");
        echo "- Added 'has_ac' column to classrooms\n";
    }
    if (!in_array('has_audio_system', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN has_audio_system TINYINT(1) NOT NULL DEFAULT 1 AFTER has_ac");
        echo "- Added 'has_audio_system' column to classrooms\n";
    }
    if (!in_array('facilities', $cols)) {
        $db->exec("ALTER TABLE classrooms ADD COLUMN facilities VARCHAR(255) DEFAULT 'High-speed Wi-Fi, Projector, Mic & Speakers' AFTER has_audio_system");
        echo "- Added 'facilities' column to classrooms\n";
    }

    // Populate realistic specs for existing classrooms
    $db->exec("UPDATE classrooms SET capacity = 60, floor = 'Ground Floor', facilities = 'Digital Projector, Audio System, Wi-Fi' WHERE id = 1");
    $db->exec("UPDATE classrooms SET capacity = 80, floor = '1st Floor', facilities = 'Interactive Smart Board, Projector, AC, Wi-Fi' WHERE id = 2");
    $db->exec("UPDATE classrooms SET capacity = 45, floor = 'Ground Floor', has_smart_board = 1, facilities = '45 High-Spec Workstations, Dual Projectors, AC, High-Speed LAN' WHERE id = 3");
    $db->exec("UPDATE classrooms SET capacity = 150, floor = '2nd Floor', has_audio_system = 1, facilities = 'Surround Sound, Dual 4K Projectors, Podium Mic, AC, Tiered Seating' WHERE id = 4");
    echo "- Updated classroom specs and facilities\n";

    // 2. Create classroom_bookings table
    $db->exec("
        CREATE TABLE IF NOT EXISTS classroom_bookings (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_title VARCHAR(200) NOT NULL,
            purpose TEXT NOT NULL,
            requested_by INT(11) NOT NULL,
            classroom_id INT(11) NOT NULL,
            department_id INT(11) NULL,
            class_id INT(11) NULL,
            section_id INT(11) NULL,
            booking_date DATE NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            expected_participants INT(11) NOT NULL DEFAULT 30,
            booking_type ENUM('lecture', 'extra_class', 'seminar', 'workshop', 'presentation', 'special_event', 'maintenance', 'other') NOT NULL DEFAULT 'lecture',
            notes TEXT NULL,
            status ENUM('pending', 'approved', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
            reviewed_by INT(11) NULL,
            reviewed_at DATETIME NULL,
            admin_note TEXT NULL,
            rejection_reason TEXT NULL,
            cancellation_reason TEXT NULL,
            cancelled_by INT(11) NULL,
            cancelled_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_classroom_date_status (classroom_id, booking_date, status),
            INDEX idx_requester (requested_by, status),
            INDEX idx_date_time (booking_date, start_time, end_time),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "- Created classroom_bookings table\n";

    // 3. Create classroom_booking_audit table
    $db->exec("
        CREATE TABLE IF NOT EXISTS classroom_booking_audit (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT(11) NOT NULL,
            action VARCHAR(50) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            performed_by INT(11) NOT NULL,
            reason TEXT NULL,
            details TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_booking_audit (booking_id, created_at),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "- Created classroom_booking_audit table\n";

    // 4. Add booking_id to presentation_sessions if not exists
    $psCols = $db->query("SHOW COLUMNS FROM presentation_sessions")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('booking_id', $psCols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN booking_id INT(11) NULL DEFAULT NULL AFTER classroom_id, ADD INDEX idx_booking (booking_id)");
        echo "- Added 'booking_id' to presentation_sessions\n";
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
