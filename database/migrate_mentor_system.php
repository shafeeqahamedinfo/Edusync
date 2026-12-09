<?php
/**
 * EduSync Mentor & Mentee Management System Database Migration
 */
require_once __DIR__ . '/../config/database.php';

function runMentorMigration(): void {
    $db = getDBConnection();

    $statements = [
        "CREATE TABLE IF NOT EXISTS mentor_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            mentor_id INT NOT NULL,
            assigned_by INT NULL,
            assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            effective_from DATE NOT NULL,
            effective_to DATE NULL,
            assignment_status ENUM('active','inactive','reassigned','removed') NOT NULL DEFAULT 'active',
            reassignment_reason VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_ma_student_status (student_id, assignment_status),
            INDEX idx_ma_mentor_status (mentor_id, assignment_status),
            CONSTRAINT fk_ma_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            CONSTRAINT fk_ma_mentor FOREIGN KEY (mentor_id) REFERENCES faculty(id) ON DELETE CASCADE,
            CONSTRAINT fk_ma_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS mentor_assignment_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            previous_mentor_id INT NULL,
            new_mentor_id INT NULL,
            changed_by INT NULL,
            action_type ENUM('assigned','reassigned','removed','auto_assigned') NOT NULL DEFAULT 'assigned',
            change_reason VARCHAR(255) NULL,
            changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mah_student (student_id, changed_at),
            CONSTRAINT fk_mah_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            CONSTRAINT fk_mah_prev_mentor FOREIGN KEY (previous_mentor_id) REFERENCES faculty(id) ON DELETE SET NULL,
            CONSTRAINT fk_mah_new_mentor FOREIGN KEY (new_mentor_id) REFERENCES faculty(id) ON DELETE SET NULL,
            CONSTRAINT fk_mah_changed_by FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS mentor_meeting_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            mentor_id INT NOT NULL,
            subject VARCHAR(180) NOT NULL,
            description TEXT NULL,
            preferred_date DATE NOT NULL,
            preferred_time TIME NOT NULL,
            meeting_type ENUM('In-person','Online') NOT NULL DEFAULT 'In-person',
            request_status ENUM('Pending','Approved','Rejected','Completed','Rescheduled') NOT NULL DEFAULT 'Pending',
            mentor_response TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mmr_mentor_status (mentor_id, request_status),
            INDEX idx_mmr_student_status (student_id, request_status),
            CONSTRAINT fk_mmr_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            CONSTRAINT fk_mmr_mentor FOREIGN KEY (mentor_id) REFERENCES faculty(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS mentor_meetings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mentor_id INT NOT NULL,
            student_id INT NOT NULL,
            request_id INT NULL,
            meeting_title VARCHAR(180) NOT NULL,
            meeting_description TEXT NULL,
            meeting_date DATE NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NULL,
            meeting_type ENUM('In-person','Online') NOT NULL DEFAULT 'In-person',
            meeting_status ENUM('Scheduled','Approved','Rejected','Completed','Rescheduled','Cancelled') NOT NULL DEFAULT 'Scheduled',
            rejection_reason TEXT NULL,
            mentor_remarks TEXT NULL,
            follow_up_date DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mm_mentor_status (mentor_id, meeting_status, meeting_date),
            INDEX idx_mm_student_date (student_id, meeting_date),
            CONSTRAINT fk_mm_mentor FOREIGN KEY (mentor_id) REFERENCES faculty(id) ON DELETE CASCADE,
            CONSTRAINT fk_mm_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            CONSTRAINT fk_mm_request FOREIGN KEY (request_id) REFERENCES mentor_meeting_requests(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS mentor_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mentor_id INT NOT NULL,
            student_id INT NOT NULL,
            meeting_id INT NULL,
            note_date DATE NOT NULL,
            discussion_topic VARCHAR(200) NOT NULL,
            student_concerns TEXT NULL,
            academic_guidance TEXT NULL,
            development_guidance TEXT NULL,
            action_items TEXT NULL,
            mentor_remarks TEXT NULL,
            follow_up_date DATE NULL,
            is_follow_up_done TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mn_mentor_student (mentor_id, student_id, note_date),
            CONSTRAINT fk_mn_mentor FOREIGN KEY (mentor_id) REFERENCES faculty(id) ON DELETE CASCADE,
            CONSTRAINT fk_mn_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            CONSTRAINT fk_mn_meeting FOREIGN KEY (meeting_id) REFERENCES mentor_meetings(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($statements as $sql) {
        $db->exec($sql);
    }
}

if (php_sapi_name() === 'cli' && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    runMentorMigration();
    echo "Mentor & Mentee tables migrated successfully.\n";
}
