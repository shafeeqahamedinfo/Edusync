<?php
/**
 * Migration Script: Advanced Interactive Classroom System
 * Enhances existing presentation and classroom tables with real-time participation,
 * whiteboard annotations, questions upvoting, chat, and WebSockets/WebRTC infrastructure.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Interactive Classroom System Migration...\n";

    // 1. Upgrade presentation_sessions
    echo "1. Upgrading presentation_sessions table...\n";
    $cols = array_column($db->query("SHOW COLUMNS FROM presentation_sessions")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!in_array('session_date', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN session_date DATE NULL AFTER timetable_id");
        $db->exec("UPDATE presentation_sessions SET session_date = DATE(started_at) WHERE session_date IS NULL");
        echo "   + Added session_date\n";
    }
    if (!in_array('whiteboard_active', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN whiteboard_active TINYINT(1) NOT NULL DEFAULT 0 AFTER current_slide");
        echo "   + Added whiteboard_active\n";
    }
    if (!in_array('chat_enabled', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN chat_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER whiteboard_active");
        echo "   + Added chat_enabled\n";
    }
    if (!in_array('student_drawing_enabled', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN student_drawing_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER chat_enabled");
        echo "   + Added student_drawing_enabled\n";
    }
    if (!in_array('anonymous_questions_enabled', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN anonymous_questions_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER student_drawing_enabled");
        echo "   + Added anonymous_questions_enabled\n";
    }
    if (!in_array('attendance_session_id', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN attendance_session_id INT NULL AFTER classroom_id");
        echo "   + Added attendance_session_id\n";
    }
    if (!in_array('webrtc_active', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN webrtc_active TINYINT(1) NOT NULL DEFAULT 0");
        echo "   + Added webrtc_active\n";
    }
    if (!in_array('active_screen_share', $cols)) {
        $db->exec("ALTER TABLE presentation_sessions ADD COLUMN active_screen_share TINYINT(1) NOT NULL DEFAULT 0");
        echo "   + Added active_screen_share\n";
    }

    // 2. Upgrade presentation_participants
    echo "2. Upgrading presentation_participants table...\n";
    $pCols = array_column($db->query("SHOW COLUMNS FROM presentation_participants")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!in_array('hand_raised', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN hand_raised TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        echo "   + Added hand_raised\n";
    }
    if (!in_array('hand_raised_at', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN hand_raised_at DATETIME NULL AFTER hand_raised");
        echo "   + Added hand_raised_at\n";
    }
    if (!in_array('drawing_permitted', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN drawing_permitted TINYINT(1) NOT NULL DEFAULT 0 AFTER hand_raised_at");
        echo "   + Added drawing_permitted\n";
    }
    if (!in_array('left_at', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN left_at DATETIME NULL AFTER drawing_permitted");
        echo "   + Added left_at\n";
    }
    if (!in_array('connection_status', $pCols)) {
        $db->exec("ALTER TABLE presentation_participants ADD COLUMN connection_status VARCHAR(20) NOT NULL DEFAULT 'connected' AFTER left_at");
        echo "   + Added connection_status\n";
    }

    // 3. Upgrade classroom_questions
    echo "3. Upgrading classroom_questions table...\n";
    $qCols = array_column($db->query("SHOW COLUMNS FROM classroom_questions")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!in_array('is_anonymous', $qCols)) {
        $db->exec("ALTER TABLE classroom_questions ADD COLUMN is_anonymous TINYINT(1) NOT NULL DEFAULT 0 AFTER question_text");
        echo "   + Added is_anonymous\n";
    }
    if (!in_array('is_pinned', $qCols)) {
        $db->exec("ALTER TABLE classroom_questions ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER is_anonymous");
        echo "   + Added is_pinned\n";
    }
    if (!in_array('upvotes', $qCols)) {
        $db->exec("ALTER TABLE classroom_questions ADD COLUMN upvotes INT NOT NULL DEFAULT 0 AFTER is_pinned");
        echo "   + Added upvotes\n";
    }
    if (!in_array('status', $qCols)) {
        $db->exec("ALTER TABLE classroom_questions ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER upvotes");
        echo "   + Added status\n";
    }

    // 4. Create classroom_question_votes
    echo "4. Setting up classroom_question_votes...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_question_votes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `question_id` INT NOT NULL,
            `student_id` INT NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_question_vote` (`question_id`, `student_id`),
            FOREIGN KEY (`question_id`) REFERENCES `classroom_questions`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_question_votes ready\n";

    // 5. Create classroom_answers
    echo "5. Setting up classroom_answers...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_answers` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `question_id` INT NOT NULL,
            `faculty_id` INT NOT NULL,
            `answer_text` TEXT NOT NULL,
            `is_private` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`question_id`) REFERENCES `classroom_questions`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`faculty_id`) REFERENCES `faculty`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_answers ready\n";

    // 6. Create classroom_chat_messages
    echo "6. Setting up classroom_chat_messages...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_chat_messages` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `session_id` INT NOT NULL,
            `user_id` INT NOT NULL,
            `user_name` VARCHAR(100) NOT NULL,
            `user_role` VARCHAR(20) NOT NULL,
            `message` TEXT NOT NULL,
            `is_moderated` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_chat_session_time` (`session_id`, `created_at`),
            FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_chat_messages ready\n";

    // 7. Create classroom_events (real-time stream)
    echo "7. Setting up classroom_events...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_events` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `session_id` INT NOT NULL,
            `user_id` INT NOT NULL,
            `event_type` VARCHAR(50) NOT NULL,
            `payload` JSON NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_events_session_id` (`session_id`, `id`),
            FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_events ready\n";

    // 8. Create classroom_whiteboard_snapshots
    echo "8. Setting up classroom_whiteboard_snapshots...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_whiteboard_snapshots` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `session_id` INT NOT NULL,
            `slide_number` INT NULL,
            `created_by` INT NOT NULL,
            `image_path` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_whiteboard_snapshots ready\n";

    // 9. Create classroom_resources
    echo "9. Setting up classroom_resources...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_resources` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `session_id` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `resource_type` ENUM('file', 'link', 'note') NOT NULL DEFAULT 'file',
            `file_path` VARCHAR(255) NULL,
            `url` VARCHAR(500) NULL,
            `uploaded_by` INT NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_resources ready\n";

    // 10. Create classroom_webrtc_signals
    echo "10. Setting up classroom_webrtc_signals...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `classroom_webrtc_signals` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `session_id` INT NOT NULL,
            `sender_id` INT NOT NULL,
            `receiver_id` INT NULL,
            `signal_type` ENUM('offer', 'answer', 'candidate', 'join', 'leave', 'stop_share') NOT NULL,
            `data` JSON NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_webrtc_sess_id` (`session_id`, `id`),
            FOREIGN KEY (`session_id`) REFERENCES `presentation_sessions`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table classroom_webrtc_signals ready\n";

    // 11. Upgrade polls table
    echo "11. Upgrading polls table...\n";
    $pollCols = array_column($db->query("SHOW COLUMNS FROM polls")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!in_array('poll_type', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN poll_type VARCHAR(30) NOT NULL DEFAULT 'single_choice' AFTER question");
        echo "   + Added poll_type\n";
    }
    if (!in_array('is_anonymous', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN is_anonymous TINYINT(1) NOT NULL DEFAULT 0 AFTER poll_type");
        echo "   + Added is_anonymous\n";
    }
    if (!in_array('correct_option_id', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN correct_option_id INT NULL AFTER is_anonymous");
        echo "   + Added correct_option_id\n";
    }
    if (!in_array('timer_seconds', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN timer_seconds INT NOT NULL DEFAULT 60 AFTER correct_option_id");
        echo "   + Added timer_seconds\n";
    }
    if (!in_array('points', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN points INT NOT NULL DEFAULT 1 AFTER timer_seconds");
        echo "   + Added points\n";
    }
    if (!in_array('show_results', $pollCols)) {
        $db->exec("ALTER TABLE polls ADD COLUMN show_results TINYINT(1) NOT NULL DEFAULT 1 AFTER points");
        echo "   + Added show_results\n";
    }

    // 12. Set up compatibility views
    echo "12. Creating compatibility views...\n";
    $db->exec("CREATE OR REPLACE VIEW `classroom_sessions` AS SELECT * FROM `presentation_sessions`");
    $db->exec("CREATE OR REPLACE VIEW `classroom_participants` AS SELECT * FROM `presentation_participants`");
    $db->exec("CREATE OR REPLACE VIEW `classroom_polls` AS SELECT * FROM `polls`");
    $db->exec("CREATE OR REPLACE VIEW `classroom_poll_options` AS SELECT * FROM `poll_options`");
    $db->exec("CREATE OR REPLACE VIEW `classroom_poll_responses` AS SELECT * FROM `poll_responses`");
    echo "   + Compatibility views created\n";

    echo "\nInteractive Classroom System Migration Completed Successfully!\n";

} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
