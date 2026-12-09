<?php
/**
 * EduSync 2.0 – Migration Script: Academic Intelligence and Performance Monitoring
 * Creates:
 *  - academic_alert_rules
 *  - academic_alerts
 *  - academic_followups
 *  - academic_report_logs
 *  - updates internal_marks with is_published, is_approved if missing
 *  - seeds default rules, grading settings, and baseline sample records
 */

require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "=== Starting Academic Intelligence Migration ===\n";

    // 1. Create academic_alert_rules table
    echo "1. Creating academic_alert_rules table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `academic_alert_rules` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `rule_code` VARCHAR(50) NOT NULL UNIQUE,
        `rule_name` VARCHAR(150) NOT NULL,
        `description` TEXT NOT NULL,
        `category` ENUM('attendance', 'assignment', 'assessment', 'trend') NOT NULL,
        `threshold_value` DECIMAL(8,2) NOT NULL,
        `threshold_condition` VARCHAR(10) NOT NULL DEFAULT '<',
        `severity` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
        `recommended_action` TEXT NOT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `model_type` ENUM('rule_engine', 'ml_model') NOT NULL DEFAULT 'rule_engine',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "   + Table academic_alert_rules is ready\n";

    // 2. Seed Default Configurable Rules
    echo "2. Seeding default alert rules...\n";
    $defaultRules = [
        [
            'rule_code' => 'ATTENDANCE_BELOW_THRESHOLD',
            'rule_name' => 'Attendance Below Minimum Threshold',
            'description' => 'Student overall or subject-specific attendance percentage is below the institutional requirement of 75%.',
            'category' => 'attendance',
            'threshold_value' => 75.00,
            'threshold_condition' => '<',
            'severity' => 'high',
            'recommended_action' => 'Schedule academic mentoring; verify medical leave/duty slips; issue formal attendance warning letter to student.',
            'model_type' => 'rule_engine'
        ],
        [
            'rule_code' => 'REPEATED_ABSENCES',
            'rule_name' => 'Repeated / Consecutive Absences',
            'description' => 'Student was marked absent in two or more recent lecture periods for the same subject.',
            'category' => 'attendance',
            'threshold_value' => 2.00,
            'threshold_condition' => '>=',
            'severity' => 'medium',
            'recommended_action' => 'Contact student via portal notification; confirm well-being and identify any barrier to class attendance.',
            'model_type' => 'rule_engine'
        ],
        [
            'rule_code' => 'MISSING_ASSIGNMENTS',
            'rule_name' => 'Past-Due Unsubmitted Coursework Assignments',
            'description' => 'Student has one or more assignments past deadline without an approved submission record.',
            'category' => 'assignment',
            'threshold_value' => 1.00,
            'threshold_condition' => '>=',
            'severity' => 'medium',
            'recommended_action' => 'Send urgent submission reminder; offer academic peer tutoring; grant brief makeup window if extenuating factors exist.',
            'model_type' => 'rule_engine'
        ],
        [
            'rule_code' => 'LOW_ASSESSMENT_MARKS',
            'rule_name' => 'Low Continuous Assessment Test Marks',
            'description' => 'Student scored below passing benchmark (< 50% or < 40%) in continuous internal assessments (IT1/IT2/Model Exam).',
            'category' => 'assessment',
            'threshold_value' => 50.00,
            'threshold_condition' => '<',
            'severity' => 'high',
            'recommended_action' => 'Provide targeted remedial lecture materials; schedule one-on-one doubt clearing sessions with faculty.',
            'model_type' => 'rule_engine'
        ],
        [
            'rule_code' => 'DECLINING_PERFORMANCE',
            'rule_name' => 'Declining Performance Across Assessments',
            'description' => 'Student exhibited a downward trend of 10% or more between successive internal tests (e.g. IT2 dropped compared to IT1).',
            'category' => 'trend',
            'threshold_value' => 10.00,
            'threshold_condition' => '>=',
            'severity' => 'critical',
            'recommended_action' => 'Conduct counseling interview; diagnose conceptual learning bottlenecks; formulate a structured academic recovery plan.',
            'model_type' => 'rule_engine'
        ]
    ];

    $ruleStmt = $db->prepare("INSERT INTO academic_alert_rules 
        (rule_code, rule_name, description, category, threshold_value, threshold_condition, severity, recommended_action, is_active, model_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE
            rule_name = VALUES(rule_name),
            description = VALUES(description),
            category = VALUES(category),
            threshold_value = VALUES(threshold_value),
            threshold_condition = VALUES(threshold_condition),
            severity = VALUES(severity),
            recommended_action = VALUES(recommended_action),
            model_type = VALUES(model_type)");

    foreach ($defaultRules as $r) {
        $ruleStmt->execute([
            $r['rule_code'],
            $r['rule_name'],
            $r['description'],
            $r['category'],
            $r['threshold_value'],
            $r['threshold_condition'],
            $r['severity'],
            $r['recommended_action'],
            $r['model_type']
        ]);
    }
    echo "   + Seeded 5 default early warning rules\n";

    // 3. Create academic_alerts table
    echo "3. Creating academic_alerts table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `academic_alerts` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `subject_id` INT NULL,
        `rule_id` INT NULL,
        `rule_code` VARCHAR(50) NOT NULL,
        `severity` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
        `title` VARCHAR(255) NOT NULL,
        `reason` TEXT NOT NULL,
        `evidence_data` JSON NULL,
        `model_type` VARCHAR(50) NOT NULL DEFAULT 'rule_engine',
        `confidence_score` DECIMAL(5,2) DEFAULT 100.00,
        `recommended_action` TEXT NOT NULL,
        `status` ENUM('Active', 'Reviewed', 'Follow-up Required', 'Resolved') NOT NULL DEFAULT 'Active',
        `last_reviewed_by` INT NULL,
        `last_reviewed_at` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_alert_student (`student_id`),
        INDEX idx_alert_subject (`subject_id`),
        INDEX idx_alert_status (`status`),
        INDEX idx_alert_severity (`severity`),
        INDEX idx_alert_rule (`rule_code`),
        CONSTRAINT fk_alert_student FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "   + Table academic_alerts is ready\n";

    // 4. Create academic_followups table
    echo "4. Creating academic_followups table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `academic_followups` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `alert_id` INT NULL,
        `student_id` INT NOT NULL,
        `faculty_id` INT NULL,
        `recorded_by_user_id` INT NOT NULL,
        `action_type` VARCHAR(50) NOT NULL,
        `previous_status` VARCHAR(50) NULL,
        `new_status` VARCHAR(50) NULL,
        `notes` TEXT NOT NULL,
        `support_action_taken` TEXT NULL,
        `followup_date` DATE NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_fu_alert (`alert_id`),
        INDEX idx_fu_student (`student_id`),
        INDEX idx_fu_faculty (`faculty_id`),
        CONSTRAINT fk_fu_student FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "   + Table academic_followups is ready\n";

    // 5. Create academic_report_logs table
    echo "5. Creating academic_report_logs table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `academic_report_logs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `report_type` VARCHAR(100) NOT NULL,
        `filters_applied` TEXT NULL,
        `export_format` ENUM('view', 'csv', 'print', 'pdf') NOT NULL DEFAULT 'view',
        `records_count` INT NOT NULL DEFAULT 0,
        `ip_address` VARCHAR(45) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rpt_user (`user_id`),
        INDEX idx_rpt_type (`report_type`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "   + Table academic_report_logs is ready\n";

    // 6. Check and add is_published, is_approved columns to internal_marks
    echo "6. Checking internal_marks table columns...\n";
    $col = $db->query("SHOW COLUMNS FROM internal_marks LIKE 'is_published'")->fetch();
    if (!$col) {
        $db->exec("ALTER TABLE internal_marks ADD COLUMN `is_published` TINYINT(1) NOT NULL DEFAULT 1 AFTER `total_marks`");
        echo "   + Added is_published column to internal_marks\n";
    }

    $col2 = $db->query("SHOW COLUMNS FROM internal_marks LIKE 'is_approved'")->fetch();
    if (!$col2) {
        $db->exec("ALTER TABLE internal_marks ADD COLUMN `is_approved` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_published`");
        echo "   + Added is_approved column to internal_marks\n";
    }

    // 7. Seed System Settings for Grading & Assessment Rules
    echo "7. Seeding system settings for academic policies...\n";
    $academicSettings = [
        [
            'setting_key' => 'grading_pass_mark',
            'setting_value' => '40',
            'description' => 'Minimum percentage required to pass a subject assessment'
        ],
        [
            'setting_key' => 'grading_distinction_mark',
            'setting_value' => '75',
            'description' => 'Minimum percentage required for First Class with Distinction'
        ],
        [
            'setting_key' => 'academic_alert_auto_evaluate',
            'setting_value' => '1',
            'description' => 'Automatically evaluate academic early warning rules upon dashboard telemetry load'
        ]
    ];

    $setStmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, description, updated_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE description = VALUES(description)");
    foreach ($academicSettings as $s) {
        $setStmt->execute([$s['setting_key'], $s['setting_value'], $s['description']]);
    }

    echo "=== Academic Intelligence Migration Completed Successfully! ===\n";

} catch (Exception $e) {
    echo "Migration Error: " . $e->getMessage() . "\n";
    exit(1);
}
