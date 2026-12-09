-- EduSync Database Schema
-- MySQL / MariaDB 8+ compatible

CREATE DATABASE IF NOT EXISTS `edusync_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `edusync_db`;

SET FOREIGN_KEY_CHECKS = 0;

-- Drop tables if needed for clean setup
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `internal_marks`;
DROP TABLE IF EXISTS `study_materials`;
DROP TABLE IF EXISTS `assignment_submissions`;
DROP TABLE IF EXISTS `assignments`;
DROP TABLE IF EXISTS `feedback`;
DROP TABLE IF EXISTS `poll_responses`;
DROP TABLE IF EXISTS `poll_options`;
DROP TABLE IF EXISTS `polls`;
DROP TABLE IF EXISTS `classroom_questions`;
DROP TABLE IF EXISTS `presentation_slides`;
DROP TABLE IF EXISTS `presentation_participants`;
DROP TABLE IF EXISTS `presentation_sessions`;
DROP TABLE IF EXISTS `presentation_files`;
DROP TABLE IF EXISTS `attendance_attempts`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `attendance_sessions`;
DROP TABLE IF EXISTS `timetable_changes`;
DROP TABLE IF EXISTS `timetables`;
DROP TABLE IF EXISTS `timetable_periods`;
DROP TABLE IF EXISTS `faculty_subjects`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `faculty`;
DROP TABLE IF EXISTS `classrooms`;
DROP TABLE IF EXISTS `sections`;
DROP TABLE IF EXISTS `semesters`;
DROP TABLE IF EXISTS `academic_years`;
DROP TABLE IF EXISTS `departments`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Roles
CREATE TABLE `roles` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Users (Authentication & Credential store)
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role_id` INT NOT NULL,
    `role_name` ENUM('Admin', 'Faculty', 'Student') NOT NULL,
    `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    `last_login` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Departments
CREATE TABLE `departments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(20) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `hod_name` VARCHAR(100) NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Academic Years
CREATE TABLE `academic_years` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `year_name` VARCHAR(50) NOT NULL UNIQUE,
    `is_current` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Semesters
CREATE TABLE `semesters` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `semester_number` INT NOT NULL UNIQUE,
    `semester_name` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Sections
CREATE TABLE `sections` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `department_id` INT NOT NULL,
    `name` VARCHAR(50) NOT NULL,
    `academic_year_id` INT NOT NULL,
    `semester_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Classrooms (GPS Geo-Fenced)
CREATE TABLE `classrooms` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `classroom_name` VARCHAR(100) NOT NULL,
    `building_name` VARCHAR(100) NOT NULL,
    `room_number` VARCHAR(50) NOT NULL UNIQUE,
    `building` VARCHAR(100) NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `allowed_radius` INT NOT NULL DEFAULT 50,
    `allowed_radius_meters` INT NOT NULL DEFAULT 50,
    `max_gps_accuracy` INT NOT NULL DEFAULT 100,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Faculty
CREATE TABLE `faculty` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE,
    `employee_id` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `mobile` VARCHAR(20) NULL,
    `department_id` INT NOT NULL,
    `designation` VARCHAR(100) NOT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Students
CREATE TABLE `students` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE,
    `register_number` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `mobile` VARCHAR(20) NULL,
    `department_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `academic_year_id` INT NOT NULL,
    `semester_id` INT NOT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Subjects
CREATE TABLE `subjects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `subject_code` VARCHAR(30) NOT NULL UNIQUE,
    `subject_name` VARCHAR(150) NOT NULL,
    `department_id` INT NOT NULL,
    `semester_id` INT NOT NULL,
    `credits` INT NOT NULL DEFAULT 3,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Faculty Subject Allocations
CREATE TABLE `faculty_subjects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `section_id` INT NULL,
    `academic_year_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Timetable Working Periods & Intervals
CREATE TABLE `timetable_periods` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `period_number` INT NOT NULL UNIQUE,
    `period_name` VARCHAR(50) NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `is_break` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Timetables (Master Schedules)
CREATE TABLE `timetables` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `academic_year_id` INT NOT NULL DEFAULT 2,
    `semester_id` INT NOT NULL DEFAULT 5,
    `department_id` INT NOT NULL DEFAULT 1,
    `day_of_week` ENUM('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday') NOT NULL,
    `period_number` INT NOT NULL DEFAULT 1,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `status` ENUM('scheduled', 'cancelled', 'rescheduled', 'completed') NOT NULL DEFAULT 'scheduled',
    `created_by` INT NULL,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `classroom_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Timetable Change Audits & Notification Logs
CREATE TABLE `timetable_changes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `timetable_id` INT NOT NULL,
    `change_type` ENUM('created', 'updated', 'rescheduled', 'cancelled', 'classroom_changed', 'faculty_changed') NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `old_details` JSON NULL,
    `new_details` JSON NULL,
    `changed_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Dynamic Attendance Sessions
CREATE TABLE `attendance_sessions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` VARCHAR(50) NULL,
    `session_code` VARCHAR(50) NOT NULL UNIQUE,
    `timetable_id` INT NULL,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `classroom_id` INT NOT NULL,
    `attendance_method` ENUM('QR', 'PIN', 'QR_PIN') NOT NULL DEFAULT 'QR',
    `qr_token` VARCHAR(64) NULL,
    `pin_code` VARCHAR(10) NULL,
    `qr_expires_at` DATETIME NULL,
    `pin_expires_at` DATETIME NULL,
    `token` VARCHAR(64) NULL,
    `token_expires_at` DATETIME NULL,
    `expiration_seconds` INT NOT NULL DEFAULT 60,
    `start_time` TIME NULL,
    `end_time` TIME NULL,
    `geo_latitude` DECIMAL(10, 8) NULL,
    `geo_longitude` DECIMAL(11, 8) NULL,
    `geo_radius` INT NOT NULL DEFAULT 50,
    `status` ENUM('active', 'expired', 'closed') DEFAULT 'active',
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Attendance Records
CREATE TABLE `attendance` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `classroom_id` INT NULL,
    `section_id` INT NOT NULL DEFAULT 1,
    `attendance_method` ENUM('QR', 'PIN', 'QR_PIN') NOT NULL DEFAULT 'QR',
    `date` DATE NOT NULL,
    `time` TIME NOT NULL,
    `attendance_date` DATE NOT NULL,
    `attendance_time` TIME NOT NULL,
    `latitude` DECIMAL(10, 8) NULL,
    `longitude` DECIMAL(11, 8) NULL,
    `gps_accuracy` DECIMAL(8, 2) NOT NULL DEFAULT 8.00,
    `calculated_distance` DECIMAL(8, 2) NULL,
    `distance_from_classroom` DECIMAL(8, 2) NULL,
    `allowed_radius` INT NOT NULL DEFAULT 50,
    `qr_verified` ENUM('YES', 'NO', 'N/A') NOT NULL DEFAULT 'N/A',
    `pin_verified` ENUM('YES', 'NO', 'N/A') NOT NULL DEFAULT 'N/A',
    `geo_verified` ENUM('YES', 'NO') NOT NULL DEFAULT 'YES',
    `validation_status` ENUM('verified', 'rejected', 'pending') DEFAULT 'verified',
    `attendance_status` ENUM('Present', 'Absent', 'Late') DEFAULT 'Present',
    `status` VARCHAR(20) DEFAULT 'PRESENT',
    `marked_at` DATETIME NOT NULL,
    `student_latitude` DECIMAL(10, 8) NULL,
    `student_longitude` DECIMAL(11, 8) NULL,
    `distance_meters` DECIMAL(8, 2) NULL,
    `verification_method` VARCHAR(50) DEFAULT 'QR_GPS',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_student_session` (`session_id`, `student_id`),
    FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Attendance Verification Attempts (Security & Audit)
CREATE TABLE `attendance_attempts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NULL,
    `student_id` INT NOT NULL,
    `latitude` DECIMAL(10, 8) NULL,
    `longitude` DECIMAL(11, 8) NULL,
    `gps_accuracy` DECIMAL(8, 2) NULL DEFAULT 8.00,
    `calculated_distance` DECIMAL(8, 2) NULL,
    `distance_meters` DECIMAL(8, 2) NULL,
    `status` ENUM('success', 'failed_geofence', 'failed_expired', 'failed_duplicate', 'failed_token') NOT NULL,
    `failure_reason` VARCHAR(255) NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` TEXT NULL,
    `attempted_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 16. Presentation Files
CREATE TABLE `presentation_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_type` VARCHAR(150) NOT NULL,
    `total_slides` INT NOT NULL DEFAULT 1,
    `status` ENUM('ready', 'processing', 'archived') DEFAULT 'ready',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Presentation Classroom Sessions
CREATE TABLE `presentation_sessions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_code` VARCHAR(6) NOT NULL UNIQUE,
    `timetable_id` INT NULL,
    `presentation_id` INT NOT NULL,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `classroom_id` INT NULL,
    `current_slide` INT NOT NULL DEFAULT 1,
    `total_slides` INT NOT NULL DEFAULT 1,
    `status` ENUM('active', 'paused', 'ended') DEFAULT 'active',
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME NULL,
    `last_update` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`timetable_id`) REFERENCES `timetables`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`presentation_id`) REFERENCES `presentation_files`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Presentation Participants
CREATE TABLE `presentation_participants` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `joined_at` DATETIME NOT NULL,
    `last_ping` DATETIME NOT NULL,
    `status` ENUM('active', 'left') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_participant` (`session_id`, `student_id`),
    FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 19. Presentation Slides
CREATE TABLE `presentation_slides` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `presentation_id` INT NOT NULL,
    `slide_number` INT NOT NULL,
    `title` VARCHAR(255) NULL,
    `content_text` TEXT NULL,
    `image_path` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_pres_slide` (`presentation_id`, `slide_number`),
    FOREIGN KEY (`presentation_id`) REFERENCES `presentation_files`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 20. Classroom Questions
CREATE TABLE `classroom_questions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `question_text` TEXT NOT NULL,
    `answer_text` TEXT NULL,
    `is_answered` TINYINT(1) DEFAULT 0,
    `answered_by` INT NULL,
    `answered_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 21. Polls
CREATE TABLE `polls` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NOT NULL,
    `faculty_id` INT NOT NULL,
    `question` TEXT NOT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL,
    FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 22. Poll Options
CREATE TABLE `poll_options` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT NOT NULL,
    `option_text` VARCHAR(255) NOT NULL,
    `option_order` INT NOT NULL DEFAULT 1,
    `votes_count` INT NOT NULL DEFAULT 0,
    FOREIGN KEY (`poll_id`) REFERENCES `polls`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 23. Poll Responses
CREATE TABLE `poll_responses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT NOT NULL,
    `option_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `voted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_poll_student` (`poll_id`, `student_id`),
    FOREIGN KEY (`poll_id`) REFERENCES `polls`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`option_id`) REFERENCES `poll_options`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 24. Classroom Feedback
CREATE TABLE `feedback` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
    `feedback_text` TEXT NULL,
    `suggestion_text` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_session_feedback` (`session_id`, `student_id`),
    FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 25. Assignments
CREATE TABLE `assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `section_id` INT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NOT NULL,
    `deadline` DATETIME NOT NULL,
    `max_marks` INT NOT NULL DEFAULT 100,
    `attachment_path` VARCHAR(255) NULL,
    `status` ENUM('active', 'closed', 'archived') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 26. Assignment Submissions
CREATE TABLE `assignment_submissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `assignment_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `submission_text` TEXT NULL,
    `file_path` VARCHAR(255) NULL,
    `submitted_at` DATETIME NOT NULL,
    `marks_obtained` DECIMAL(5, 2) NULL,
    `feedback` TEXT NULL,
    `graded_at` DATETIME NULL,
    `graded_by` INT NULL,
    UNIQUE KEY `unique_student_assignment` (`assignment_id`, `student_id`),
    FOREIGN KEY (`assignment_id`) REFERENCES `assignments`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 27. Study Materials
CREATE TABLE `study_materials` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `department_id` INT NOT NULL,
    `semester_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `unit_number` INT NOT NULL DEFAULT 1,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_type` VARCHAR(150) NOT NULL,
    `file_size` INT NOT NULL DEFAULT 0,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 28. Internal Marks
CREATE TABLE `internal_marks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `internal_test_1` DECIMAL(5, 2) DEFAULT 0.00,
    `internal_test_2` DECIMAL(5, 2) DEFAULT 0.00,
    `assignment_marks` DECIMAL(5, 2) DEFAULT 0.00,
    `attendance_marks` DECIMAL(5, 2) DEFAULT 0.00,
    `model_exam` DECIMAL(5, 2) DEFAULT 0.00,
    `other_marks` DECIMAL(5, 2) DEFAULT 0.00,
    `total_marks` DECIMAL(5, 2) DEFAULT 0.00,
    `entered_by` INT NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_student_subject_marks` (`student_id`, `subject_id`),
    FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`entered_by`) REFERENCES `faculty`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 29. Notifications
CREATE TABLE `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `type` VARCHAR(50) DEFAULT 'general',
    `link` VARCHAR(255) NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 30. Audit Logs
CREATE TABLE `audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) NULL,
    `entity_id` INT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 31. System Settings
CREATE TABLE `system_settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT NOT NULL,
    `description` VARCHAR(255) NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
