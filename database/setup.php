<?php
/**
 * EduSync Complete Database Installer & Seeder
 * Can be run via CLI or browser: http://localhost/edu/database/setup.php
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/html; charset=utf-8');

try {
    $db = getDBConnection();
    echo "<h2>EduSync Database Initialization</h2>";

    // 1. Run Schema
    $schemaFile = __DIR__ . '/schema.sql';
    if (!file_exists($schemaFile)) {
        throw new Exception("schema.sql file not found.");
    }
    $schemaSql = file_get_contents($schemaFile);
    $db->exec($schemaSql);
    echo "<p style='color:green;'>✓ Database tables created successfully.</p>";

    // 2. Run Base Seed
    $seedFile = __DIR__ . '/seed.sql';
    if (file_exists($seedFile)) {
        $seedSql = file_get_contents($seedFile);
        $db->exec($seedSql);
        echo "<p style='color:green;'>✓ Base master data seeded (Departments, Semesters, Years, Classrooms, Subjects).</p>";
    }

    // 3. Create Users with secure bcrypt password hashing
    $adminPasswordHash   = password_hash('admin123', PASSWORD_BCRYPT);
    $facultyPasswordHash = password_hash('faculty123', PASSWORD_BCRYPT);
    $studentPasswordHash = password_hash('student123', PASSWORD_BCRYPT);

    // Create Admin User
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 1, 'Admin', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['admin', 'admin@edusync.edu', $adminPasswordHash]);
    $adminUserId = $db->lastInsertId() ?: 1;

    // Create Faculty 1: Dr. Alan Turing
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 2, 'Faculty', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['faculty', 'alan.turing@edusync.edu', $facultyPasswordHash]);
    $facUserId1 = $db->lastInsertId() ?: 2;

    $stmt = $db->prepare("INSERT INTO faculty (user_id, employee_id, name, email, mobile, department_id, designation) VALUES (?, 'EMP101', 'Dr. Alan Turing', 'alan.turing@edusync.edu', '+1-555-0101', 1, 'Professor & Head of Computing') ON DUPLICATE KEY UPDATE name=VALUES(name)");
    $stmt->execute([$facUserId1]);
    $facultyId1 = $db->lastInsertId() ?: 1;

    // Also support logging in with Employee ID as username:
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 2, 'Faculty', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['EMP101', 'alan.emp@edusync.edu', $facultyPasswordHash]);

    // Create Faculty 2: Prof. Ada Lovelace
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 2, 'Faculty', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['ada', 'ada.lovelace@edusync.edu', $facultyPasswordHash]);
    $facUserId2 = $db->lastInsertId() ?: 3;

    $stmt = $db->prepare("INSERT INTO faculty (user_id, employee_id, name, email, mobile, department_id, designation) VALUES (?, 'EMP102', 'Prof. Ada Lovelace', 'ada.lovelace@edusync.edu', '+1-555-0102', 1, 'Associate Professor') ON DUPLICATE KEY UPDATE name=VALUES(name)");
    $stmt->execute([$facUserId2]);
    $facultyId2 = $db->lastInsertId() ?: 2;

    // Create Student 1: Alex Johnson (username 'student' and 'REG2026001')
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['student', 'alex.johnson@edusync.edu', $studentPasswordHash]);
    $studUserId1 = $db->lastInsertId() ?: 4;

    $stmt = $db->prepare("INSERT INTO students (user_id, register_number, name, email, mobile, department_id, section_id, academic_year_id, semester_id) VALUES (?, 'REG2026001', 'Alex Johnson', 'alex.johnson@edusync.edu', '+1-555-0201', 1, 1, 2, 5) ON DUPLICATE KEY UPDATE name=VALUES(name)");
    $stmt->execute([$studUserId1]);
    $studentId1 = $db->lastInsertId() ?: 1;

    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['REG2026001', 'alex.reg@edusync.edu', $studentPasswordHash]);

    // Create Student 2: Sophia Martinez
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['REG2026002', 'sophia.m@edusync.edu', $studentPasswordHash]);
    $studUserId2 = $db->lastInsertId() ?: 5;

    $stmt = $db->prepare("INSERT INTO students (user_id, register_number, name, email, mobile, department_id, section_id, academic_year_id, semester_id) VALUES (?, 'REG2026002', 'Sophia Martinez', 'sophia.m@edusync.edu', '+1-555-0202', 1, 1, 2, 5) ON DUPLICATE KEY UPDATE name=VALUES(name)");
    $stmt->execute([$studUserId2]);
    $studentId2 = $db->lastInsertId() ?: 2;

    // Create Student 3: Liam Chen
    $stmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', 'active') ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)");
    $stmt->execute(['REG2026003', 'liam.chen@edusync.edu', $studentPasswordHash]);
    $studUserId3 = $db->lastInsertId() ?: 6;

    $stmt = $db->prepare("INSERT INTO students (user_id, register_number, name, email, mobile, department_id, section_id, academic_year_id, semester_id) VALUES (?, 'REG2026003', 'Liam Chen', 'liam.chen@edusync.edu', '+1-555-0203', 1, 1, 2, 5) ON DUPLICATE KEY UPDATE name=VALUES(name)");
    $stmt->execute([$studUserId3]);
    $studentId3 = $db->lastInsertId() ?: 3;

    echo "<p style='color:green;'>✓ Default Users, Faculty and Students registered with secure credentials.</p>";

    // 4. Assign Subjects to Faculty
    $db->exec("INSERT INTO faculty_subjects (faculty_id, subject_id, section_id, academic_year_id) VALUES
        (1, 1, 1, 2), -- Turing teaches Web Architecture to CSE-A
        (1, 3, 1, 2), -- Turing teaches Database Internals to CSE-A
        (2, 2, 1, 2), -- Ada teaches Cloud Computing to CSE-A
        (2, 4, 1, 2)  -- Ada teaches Algorithms to CSE-A
    ");

    // 5. Seed Timetable Periods & Working Hours
    $db->exec("INSERT INTO timetable_periods (period_number, period_name, start_time, end_time, is_break) VALUES
        (1, 'Period 1', '08:30:00', '09:30:00', 0),
        (2, 'Period 2', '09:30:00', '10:30:00', 0),
        (3, 'Period 3', '10:45:00', '11:45:00', 0),
        (4, 'Period 4', '11:45:00', '12:45:00', 0),
        (5, 'Lunch Break', '12:45:00', '13:45:00', 1),
        (6, 'Period 5', '13:45:00', '14:45:00', 0),
        (7, 'Period 6', '14:45:00', '15:45:00', 0),
        (8, 'Period 7', '15:45:00', '16:45:00', 0)
        ON DUPLICATE KEY UPDATE period_name=VALUES(period_name)
    ");
    echo "<p style='color:green;'>✓ Timetable periods & lunch break seeded.</p>";

    // Seed Timetable Entries with full relational attributes
    $db->exec("INSERT INTO timetables (academic_year_id, semester_id, department_id, day_of_week, period_number, start_time, end_time, status, created_by, subject_id, faculty_id, section_id, classroom_id) VALUES
        (2, 5, 1, 'Monday', 1, '09:00:00', '10:00:00', 'scheduled', 1, 1, 1, 1, 1),
        (2, 5, 1, 'Monday', 2, '10:15:00', '11:15:00', 'scheduled', 1, 2, 2, 1, 1),
        (2, 5, 1, 'Tuesday', 1, '09:00:00', '10:00:00', 'scheduled', 1, 3, 1, 1, 2),
        (2, 5, 1, 'Tuesday', 3, '11:30:00', '12:30:00', 'scheduled', 1, 4, 2, 1, 1),
        (2, 5, 1, 'Wednesday', 1, '09:00:00', '10:00:00', 'scheduled', 1, 1, 1, 1, 1),
        (2, 5, 1, 'Wednesday', 6, '14:00:00', '16:00:00', 'scheduled', 1, 1, 1, 1, 3),
        (2, 5, 1, 'Thursday', 2, '10:15:00', '11:15:00', 'scheduled', 1, 3, 1, 1, 2),
        (2, 5, 1, 'Friday', 1, '09:00:00', '10:00:00', 'scheduled', 1, 2, 2, 1, 1),
        (2, 5, 1, 'Friday', 3, '11:30:00', '12:30:00', 'scheduled', 1, 4, 2, 1, 1)
    ");
    echo "<p style='color:green;'>✓ Timetable seeded.</p>";

    // 6. Create sample presentations with interactive slides
    $stmt = $db->prepare("INSERT INTO presentation_files (faculty_id, subject_id, title, file_name, file_path, file_type, total_slides, status) VALUES (?, 1, 'Modern Web Architecture & Microservices', 'web_architecture.pdf', 'uploads/presentations/web_architecture.pdf', 'application/pdf', 5, 'ready')");
    $stmt->execute([1]);
    $presId = $db->lastInsertId() ?: 1;

    $slides = [
        [1, '1. Introduction to Modern Web Architecture', 'Overview of Client-Server Models, Single-Page Apps (SPAs), Server-Side Rendering (SSR), and RESTful APIs. Core communication protocols: HTTP/2, HTTP/3, and WebSockets.', 'Introduce learning objectives and high-level architectural view.'],
        [2, '2. Secure Dynamic Token QR Authentication', 'How dynamic QR codes prevent replay attacks: Time-based token rotation (TOTP-like), server session hashing, and millisecond expiration window.', 'Emphasize why static QR codes fail in high-stakes classroom attendance.'],
        [3, '3. Browser Geo-Fencing & The Haversine Formula', 'Calculating geographical distance on spherical Earth:\nDistance d = 2 * r * arcsin(sqrt(sin²(Δlat/2) + cos(lat1)*cos(lat2)*sin²(Δlon/2))).\nAllowed threshold comparison in meters.', 'Explain GPS accuracy tolerances in real indoor academic buildings.'],
        [4, '4. Real-Time Classroom Interaction & Slide Sync', 'Bi-directional slide synchronization: Teacher broadcasts active slide pointer; connected student viewers automatically receive updates without page reload. Integrated live questions and instant polling tally.', 'Highlight seamless student engagement and zero-lag experience.'],
        [5, '5. Comprehensive Academic Performance Metric', 'Holistic grading metrics combining Attendance Weightage (10%), Continuous Internal Evaluations (40%), Model Examinations (30%), and Assignment Mastery (20%).', 'Open the floor for questions and launch the live poll.']
    ];

    $slideStmt = $db->prepare("INSERT INTO presentation_slides (presentation_id, slide_number, title, content_text, notes) VALUES (?, ?, ?, ?, ?)");
    foreach ($slides as $sl) {
        $slideStmt->execute([$presId, $sl[0], $sl[1], $sl[2], $sl[3]]);
    }
    echo "<p style='color:green;'>✓ Interactive presentation and 5 slides seeded.</p>";

    // 7. Seed Sample Assignments
    $db->exec("INSERT INTO assignments (faculty_id, subject_id, section_id, title, description, deadline, max_marks, status) VALUES
        (1, 1, 1, 'Assignment 1: Responsive Dashboard UI Implementation', 'Implement a clean responsive dashboard using Bootstrap 5 and vanilla JavaScript with mobile support.', DATE_ADD(NOW(), INTERVAL 7 DAY), 100, 'active'),
        (1, 3, 1, 'Assignment 2: MySQL Indexing & Query Optimization', 'Analyze query execution plans, design B-Tree composite indexes, and benchmark retrieval latency.', DATE_ADD(NOW(), INTERVAL 14 DAY), 50, 'active')
    ");

    // Seed Sample Submission for student 1
    $db->exec("INSERT INTO assignment_submissions (assignment_id, student_id, submission_text, submitted_at, marks_obtained, feedback, graded_at, graded_by) VALUES
        (1, 1, 'Dashboard completed with mobile collapse, dark theme support and Chart.js integration.', NOW(), 92.50, 'Excellent design and code organization. Responsive breakpoints well calibrated.', NOW(), 1)
    ");

    // 8. Seed Study Materials
    $db->exec("INSERT INTO study_materials (faculty_id, department_id, semester_id, subject_id, unit_number, title, description, file_path, file_type, file_size) VALUES
        (1, 1, 5, 1, 1, 'Unit 1: Full-Stack Web Architecture Lecture Notes', 'Comprehensive handbook covering HTTP/3, CORS, REST conventions, and reactive state management.', 'uploads/materials/unit1_web_architecture.pdf', 'pdf', 2450000),
        (1, 1, 5, 1, 2, 'Unit 2: Dynamic QR & Real-Time Sync Protocols', 'Technical guide on implementing WebSocket and polling fallbacks with token rotation.', 'uploads/materials/unit2_sync_protocols.pdf', 'pdf', 1890000),
        (1, 1, 5, 3, 1, 'Unit 1: Relational Engine Internals & InnoDB Storage', 'Deep dive into InnoDB redo logs, buffer pools, page allocation and ACID isolation levels.', 'uploads/materials/unit1_database_internals.pdf', 'pdf', 3120000)
    ");

    // 9. Seed Internal Marks
    $db->exec("INSERT INTO internal_marks (student_id, subject_id, internal_test_1, internal_test_2, assignment_marks, attendance_marks, model_exam, other_marks, total_marks, entered_by) VALUES
        (1, 1, 46.50, 48.00, 19.50, 10.00, 88.00, 5.00, 89.20, 1),
        (1, 3, 44.00, 45.50, 18.00, 9.50, 82.00, 4.50, 83.50, 1),
        (2, 1, 42.00, 44.00, 18.00, 9.00, 80.00, 4.00, 81.00, 1),
        (3, 1, 38.00, 40.00, 16.00, 8.50, 75.00, 3.50, 74.50, 1)
    ");

    // 10. Seed Sample Attendance records for realistic dashboard metrics
    // Create an attendance session
    $db->exec("INSERT INTO attendance_sessions (session_code, faculty_id, subject_id, section_id, classroom_id, token, token_expires_at, expiration_seconds, status, started_at, ended_at) VALUES
        ('ATD-DEMO-001', 1, 1, 1, 1, 'DEMO_DYNAMIC_TOKEN_001', DATE_ADD(NOW(), INTERVAL 1 HOUR), 60, 'closed', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 47 HOUR)),
        ('ATD-DEMO-002', 1, 1, 1, 1, 'DEMO_DYNAMIC_TOKEN_002', DATE_ADD(NOW(), INTERVAL 1 HOUR), 60, 'closed', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 23 HOUR))
    ");

    $db->exec("INSERT INTO attendance (session_id, student_id, subject_id, section_id, status, marked_at, student_latitude, student_longitude, distance_meters, verification_method) VALUES
        (1, 1, 1, 1, 'Present', DATE_SUB(NOW(), INTERVAL 2 DAY), 12.97159800, 77.59456200, 4.20, 'QR_GPS'),
        (1, 2, 1, 1, 'Present', DATE_SUB(NOW(), INTERVAL 2 DAY), 12.97160100, 77.59456500, 6.10, 'QR_GPS'),
        (1, 3, 1, 1, 'Absent', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL, NULL, 'MANUAL'),
        (2, 1, 1, 1, 'Present', DATE_SUB(NOW(), INTERVAL 1 DAY), 12.97159900, 77.59456300, 5.00, 'QR_GPS'),
        (2, 2, 1, 1, 'Present', DATE_SUB(NOW(), INTERVAL 1 DAY), 12.97160300, 77.59456800, 8.50, 'QR_GPS'),
        (2, 3, 1, 1, 'Present', DATE_SUB(NOW(), INTERVAL 1 DAY), 12.97159500, 77.59456000, 11.20, 'QR_GPS')
    ");

    // 11. Seed Notifications
    $db->exec("INSERT INTO notifications (user_id, title, message, type, link) VALUES
        ($studUserId1, 'Welcome to EduSync', 'Your academic portal account is active. Check today schedule and attendance.', 'general', '/edu/student/dashboard.php'),
        ($studUserId1, 'New Assignment Posted', 'Assignment 1: Responsive Dashboard UI Implementation has been assigned.', 'assignment', '/edu/student/assignments.php'),
        ($facUserId1, 'Welcome Dr. Turing', 'Your faculty portal has been initialized with allocated courses.', 'general', '/edu/faculty/dashboard.php')
    ");

    echo "<h3 style='color:#1e40af;'>Setup Complete! Ready to use.</h3>";
    echo "<div style='font-family:sans-serif; background:#f1f5f9; padding:15px; border-radius:8px;'>";
    echo "<h4>Default Credentials:</h4>";
    echo "<ul>";
    echo "<li><strong>Admin:</strong> Username: <code>admin</code> | Password: <code>admin123</code></li>";
    echo "<li><strong>Faculty:</strong> Username: <code>faculty</code> (or <code>EMP101</code>) | Password: <code>faculty123</code></li>";
    echo "<li><strong>Student:</strong> Username: <code>student</code> (or <code>REG2026001</code>) | Password: <code>student123</code></li>";
    echo "</ul>";
    echo "<p><a href='../login.php' style='display:inline-block; padding:10px 18px; background:#4f46e5; color:white; text-decoration:none; border-radius:6px;'>Go to EduSync Login</a></p>";
    echo "</div>";

} catch (Exception $e) {
    echo "<div style='color:red;'><h3>Setup Error:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre></div>";
}
