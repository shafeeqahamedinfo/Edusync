<?php
/**
 * Database Migration: Add Student Booking Support to Classroom Bookings
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Running Student Classroom Booking Migration...\n";

    $cols = $db->query("SHOW COLUMNS FROM classroom_bookings")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('requester_type', $cols)) {
        $db->exec("ALTER TABLE classroom_bookings ADD COLUMN requester_type ENUM('faculty', 'student') NOT NULL DEFAULT 'faculty' AFTER purpose");
        echo "- Added 'requester_type' column to classroom_bookings\n";
    }

    if (!in_array('requester_user_id', $cols)) {
        $db->exec("ALTER TABLE classroom_bookings ADD COLUMN requester_user_id INT(11) NULL AFTER requested_by");
        $db->exec("ALTER TABLE classroom_bookings ADD INDEX idx_req_user (requester_user_id)");
        echo "- Added 'requester_user_id' column to classroom_bookings\n";
    }

    // Expand booking_type enum to include study_group, project_work, student_club
    $db->exec("ALTER TABLE classroom_bookings MODIFY COLUMN booking_type ENUM(
        'lecture', 'extra_class', 'seminar', 'workshop', 'presentation', 
        'study_group', 'project_work', 'student_club', 'special_event', 'maintenance', 'other'
    ) NOT NULL DEFAULT 'lecture'");
    echo "- Updated 'booking_type' ENUM to include student booking types\n";

    // Populate requester_user_id for existing faculty bookings
    $db->exec("
        UPDATE classroom_bookings b 
        JOIN faculty f ON b.requested_by = f.id 
        SET b.requester_user_id = f.user_id, b.requester_type = 'faculty' 
        WHERE b.requester_user_id IS NULL
    ");
    echo "- Populated requester_user_id for existing records\n";

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
