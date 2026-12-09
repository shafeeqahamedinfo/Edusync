-- EduSync Seed Data

USE `edusync_db`;

-- Roles
INSERT INTO `roles` (`id`, `name`, `description`) VALUES
(1, 'Admin', 'System Administrator with full access'),
(2, 'Faculty', 'Teaching Faculty and Course Instructors'),
(3, 'Student', 'Enrolled Students')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

-- Academic Years
INSERT INTO `academic_years` (`id`, `year_name`, `is_current`) VALUES
(1, '2025-2026', 0),
(2, '2026-2027', 1)
ON DUPLICATE KEY UPDATE `year_name`=VALUES(`year_name`);

-- Semesters
INSERT INTO `semesters` (`id`, `semester_number`, `semester_name`) VALUES
(1, 1, 'Semester 1'),
(2, 2, 'Semester 2'),
(3, 3, 'Semester 3'),
(4, 4, 'Semester 4'),
(5, 5, 'Semester 5'),
(6, 6, 'Semester 6'),
(7, 7, 'Semester 7'),
(8, 8, 'Semester 8')
ON DUPLICATE KEY UPDATE `semester_name`=VALUES(`semester_name`);

-- Departments
INSERT INTO `departments` (`id`, `code`, `name`, `hod_name`, `status`) VALUES
(1, 'CSE', 'Computer Science and Engineering', 'Dr. Margaret Hamilton', 'active'),
(2, 'IT', 'Information Technology', 'Dr. Claude Shannon', 'active'),
(3, 'ECE', 'Electronics and Communication Engineering', 'Dr. Nikola Tesla', 'active'),
(4, 'MECH', 'Mechanical Engineering', 'Dr. James Watt', 'active')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

-- Sections
INSERT INTO `sections` (`id`, `department_id`, `name`, `academic_year_id`, `semester_id`) VALUES
(1, 1, 'CSE-A', 2, 5),
(2, 1, 'CSE-B', 2, 5),
(3, 2, 'IT-A', 2, 5),
(4, 3, 'ECE-A', 2, 3)
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

-- Classrooms (with realistic GPS coordinates for geo-fencing demo)
-- Default GPS coords set to a typical campus location; faculty/admin can update or simulate in scanner
INSERT INTO `classrooms` (`id`, `classroom_name`, `building_name`, `room_number`, `building`, `latitude`, `longitude`, `allowed_radius`, `allowed_radius_meters`, `max_gps_accuracy`, `status`) VALUES
(1, 'LH-101', 'Turing Academic Block', 'LH-101', 'Turing Academic Block', 12.97159870, 77.59456270, 100, 100, 100, 'active'),
(2, 'LH-102', 'Turing Academic Block', 'LH-102', 'Turing Academic Block', 12.97165000, 77.59462000, 80, 80, 100, 'active'),
(3, 'CS-LAB1', 'Computing Center Ground Floor', 'CS-LAB1', 'Computing Center Ground Floor', 12.97180000, 77.59480000, 50, 50, 100, 'active'),
(4, 'SEMINAR-HALL', 'Main Auditorium Annex', 'SEMINAR-HALL', 'Main Auditorium Annex', 12.97200000, 77.59500000, 150, 150, 100, 'active')
ON DUPLICATE KEY UPDATE `classroom_name`=VALUES(`classroom_name`), `room_number`=VALUES(`room_number`);

-- System Settings
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('institute_name', 'EduSync Institute of Advanced Technology', 'Institute Name'),
('academic_year', '2026-2027', 'Current Academic Year'),
('current_semester', '5', 'Current Running Semester'),
('qr_default_expiration', '60', 'Default Dynamic QR Code expiration in seconds (30, 60, 120)'),
('geofence_default_radius', '80', 'Default Classroom Allowed Radius in meters'),
('attendance_threshold', '75', 'Minimum Required Attendance Percentage'),
('allow_late_submission', '1', 'Allow students to submit assignments after deadline with flag'),
('dark_mode_enabled', '0', 'Default theme mode')
ON DUPLICATE KEY UPDATE `setting_value`=VALUES(`setting_value`);

-- Subjects
INSERT INTO `subjects` (`id`, `subject_code`, `subject_name`, `department_id`, `semester_id`, `credits`, `status`) VALUES
(1, 'CS501', 'Full-Stack Web Architecture', 1, 5, 4, 'active'),
(2, 'CS502', 'Cloud Computing & DevOps', 1, 5, 3, 'active'),
(3, 'CS503', 'Database Internals & MySQL', 1, 5, 4, 'active'),
(4, 'CS504', 'Algorithms & Complexity', 1, 5, 4, 'active'),
(5, 'IT501', 'Mobile & Responsive Web Systems', 2, 5, 3, 'active')
ON DUPLICATE KEY UPDATE `subject_name`=VALUES(`subject_name`);
