<?php
/**
 * EduSync Smart Classroom Booking & Authority Migration
 */
require_once __DIR__ . '/../config/database.php';

function runClassroomBookingSystemMigration(): void {
    $db = getDBConnection();

    // 1. Extend classrooms with type, computer, wifi, department_id
    $cCols = $db->query("SHOW COLUMNS FROM classrooms")->fetchAll(PDO::FETCH_COLUMN);
    $alterClassrooms = [
        'classroom_type' => "ALTER TABLE classrooms ADD COLUMN classroom_type VARCHAR(60) NOT NULL DEFAULT 'Lecture Hall' AFTER floor",
        'has_computer'   => "ALTER TABLE classrooms ADD COLUMN has_computer TINYINT(1) NOT NULL DEFAULT 0 AFTER has_smart_board",
        'has_wifi'       => "ALTER TABLE classrooms ADD COLUMN has_wifi TINYINT(1) NOT NULL DEFAULT 1 AFTER has_computer",
        'department_id'  => "ALTER TABLE classrooms ADD COLUMN department_id INT NULL AFTER facilities",
    ];
    foreach ($alterClassrooms as $col => $sql) {
        if (!in_array($col, $cCols, true)) $db->exec($sql);
    }

    // 2. Extend classroom_bookings with reference, completion, info_request, change_request_of_id
    $bCols = $db->query("SHOW COLUMNS FROM classroom_bookings")->fetchAll(PDO::FETCH_COLUMN);
    $alterBookings = [
        'booking_reference'    => "ALTER TABLE classroom_bookings ADD COLUMN booking_reference VARCHAR(40) NULL AFTER id",
        'info_request_note'    => "ALTER TABLE classroom_bookings ADD COLUMN info_request_note TEXT NULL AFTER admin_note",
        'change_request_of_id' => "ALTER TABLE classroom_bookings ADD COLUMN change_request_of_id INT NULL AFTER info_request_note",
        'completed_by'         => "ALTER TABLE classroom_bookings ADD COLUMN completed_by INT NULL AFTER cancelled_at",
        'completed_at'         => "ALTER TABLE classroom_bookings ADD COLUMN completed_at DATETIME NULL AFTER completed_by",
        'completion_remarks'   => "ALTER TABLE classroom_bookings ADD COLUMN completion_remarks TEXT NULL AFTER completed_at",
    ];
    foreach ($alterBookings as $col => $sql) {
        if (!in_array($col, $bCols, true)) $db->exec($sql);
    }

    // 3. Create classroom_booking_authority table
    $db->exec("
        CREATE TABLE IF NOT EXISTS classroom_booking_authority (
            id INT AUTO_INCREMENT PRIMARY KEY,
            staff_id INT NOT NULL,
            department_id INT NULL,
            assigned_by INT NULL,
            effective_from DATE NOT NULL,
            effective_to DATE NULL,
            authority_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cba_staff_status (staff_id, authority_status),
            INDEX idx_cba_dept_status (department_id, authority_status),
            CONSTRAINT fk_cba_staff FOREIGN KEY (staff_id) REFERENCES faculty(id) ON DELETE CASCADE,
            CONSTRAINT fk_cba_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
            CONSTRAINT fk_cba_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 4. Create classroom_maintenance table
    $db->exec("
        CREATE TABLE IF NOT EXISTS classroom_maintenance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            classroom_id INT NOT NULL,
            maintenance_title VARCHAR(180) NOT NULL,
            start_datetime DATETIME NOT NULL,
            end_datetime DATETIME NOT NULL,
            reason TEXT NULL,
            created_by INT NULL,
            status ENUM('active','inactive','completed') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cm_room_dates (classroom_id, status, start_datetime, end_datetime),
            CONSTRAINT fk_cm_room FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_cm_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (php_sapi_name() === 'cli' && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    runClassroomBookingSystemMigration();
    echo "Classroom booking system migration completed.\n";
}
