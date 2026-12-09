<?php
/**
 * EduSync Mentor Meeting Completion & Photo Evidence Migration
 */
require_once __DIR__ . '/../config/database.php';

function runMentorMeetingPhotosMigration(): void {
    $db = getDBConnection();

    // 1. Create mentor_meeting_photos table
    $db->exec("
        CREATE TABLE IF NOT EXISTS mentor_meeting_photos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_id INT NOT NULL,
            mentor_id INT NOT NULL,
            student_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            original_filename VARCHAR(255) NOT NULL,
            mime_type VARCHAR(80) NOT NULL,
            file_size INT NOT NULL,
            uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mmp_meeting (meeting_id),
            INDEX idx_mmp_mentor_student (mentor_id, student_id),
            CONSTRAINT fk_mmp_meeting FOREIGN KEY (meeting_id) REFERENCES mentor_meetings(id) ON DELETE CASCADE,
            CONSTRAINT fk_mmp_mentor FOREIGN KEY (mentor_id) REFERENCES faculty(id) ON DELETE CASCADE,
            CONSTRAINT fk_mmp_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Extend mentor_meetings with missing completion/evidence columns
    $existingCols = $db->query("SHOW COLUMNS FROM mentor_meetings")->fetchAll(PDO::FETCH_COLUMN);
    $alterCols = [
        'meeting_location'        => "ALTER TABLE mentor_meetings ADD COLUMN meeting_location VARCHAR(150) NULL AFTER meeting_type",
        'actual_meeting_date'     => "ALTER TABLE mentor_meetings ADD COLUMN actual_meeting_date DATE NULL AFTER meeting_date",
        'meeting_summary'         => "ALTER TABLE mentor_meetings ADD COLUMN meeting_summary TEXT NULL AFTER meeting_description",
        'student_concerns'        => "ALTER TABLE mentor_meetings ADD COLUMN student_concerns TEXT NULL AFTER meeting_summary",
        'guidance_provided'       => "ALTER TABLE mentor_meetings ADD COLUMN guidance_provided TEXT NULL AFTER student_concerns",
        'action_items'            => "ALTER TABLE mentor_meetings ADD COLUMN action_items TEXT NULL AFTER guidance_provided",
        'follow_up_required'      => "ALTER TABLE mentor_meetings ADD COLUMN follow_up_required TINYINT(1) NOT NULL DEFAULT 0 AFTER action_items",
        'completion_status'       => "ALTER TABLE mentor_meetings ADD COLUMN completion_status ENUM('PENDING','COMPLETED') NOT NULL DEFAULT 'PENDING' AFTER meeting_status",
        'completed_at'            => "ALTER TABLE mentor_meetings ADD COLUMN completed_at DATETIME NULL AFTER completion_status",
        'share_photos_with_student' => "ALTER TABLE mentor_meetings ADD COLUMN share_photos_with_student TINYINT(1) NOT NULL DEFAULT 0 AFTER follow_up_date",
        'is_editable'             => "ALTER TABLE mentor_meetings ADD COLUMN is_editable TINYINT(1) NOT NULL DEFAULT 1 AFTER completed_at"
    ];

    foreach ($alterCols as $col => $sql) {
        if (!in_array($col, $existingCols, true)) {
            $db->exec($sql);
        }
    }

    // 3. Extend mentor_meeting_photos with location metadata columns
    $photoCols = $db->query("SHOW COLUMNS FROM mentor_meeting_photos")->fetchAll(PDO::FETCH_COLUMN);
    $alterPhotoCols = [
        'location_label' => "ALTER TABLE mentor_meeting_photos ADD COLUMN location_label VARCHAR(180) NULL AFTER file_size",
        'latitude'       => "ALTER TABLE mentor_meeting_photos ADD COLUMN latitude DECIMAL(10,7) NULL AFTER location_label",
        'longitude'      => "ALTER TABLE mentor_meeting_photos ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude",
    ];
    foreach ($alterPhotoCols as $col => $sql) {
        if (!in_array($col, $photoCols, true)) {
            $db->exec($sql);
        }
    }
}

if (php_sapi_name() === 'cli' && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    runMentorMeetingPhotosMigration();
    echo "Mentor meeting photos & completion columns migrated successfully.\n";
}
