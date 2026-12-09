<?php
/**
 * Migration Script: Notifications, Alarms, and Reminders System
 * Creates and updates tables for the complete notification center, timetable alarms, and user preferences.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Starting Notifications & Alarms System Migration...\n";

    // 1. Upgrade notifications table
    echo "1. Upgrading notifications table...\n";

    // category
    $colCheck = $db->query("SHOW COLUMNS FROM notifications LIKE 'category'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE notifications ADD COLUMN category VARCHAR(50) NOT NULL DEFAULT 'system' AFTER message");
        // Migrate existing 'type' values to 'category'
        $db->exec("UPDATE notifications SET category = CASE 
            WHEN type = 'timetable' THEN 'classes'
            WHEN type = 'attendance' THEN 'attendance'
            WHEN type IN ('assignment', 'grade') THEN 'assignments'
            WHEN type = 'marks' THEN 'exams'
            ELSE 'system'
        END");
        echo "   + Added category column and mapped legacy types\n";
    }

    // priority
    $colCheck = $db->query("SHOW COLUMNS FROM notifications LIKE 'priority'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE notifications ADD COLUMN priority ENUM('low', 'normal', 'high', 'urgent') NOT NULL DEFAULT 'normal' AFTER category");
        echo "   + Added priority column\n";
    }

    // target_url
    $colCheck = $db->query("SHOW COLUMNS FROM notifications LIKE 'target_url'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE notifications ADD COLUMN target_url VARCHAR(255) NULL AFTER priority");
        $db->exec("UPDATE notifications SET target_url = link WHERE target_url IS NULL AND link IS NOT NULL");
        echo "   + Added target_url column and populated from link\n";
    }

    // read_at
    $colCheck = $db->query("SHOW COLUMNS FROM notifications LIKE 'read_at'")->fetch();
    if (!$colCheck) {
        $db->exec("ALTER TABLE notifications ADD COLUMN read_at DATETIME NULL AFTER is_read");
        $db->exec("UPDATE notifications SET read_at = created_at WHERE is_read = 1 AND read_at IS NULL");
        echo "   + Added read_at column\n";
    }

    // Add useful query indexes to notifications
    $indices = $db->query("SHOW INDEX FROM notifications")->fetchAll(PDO::FETCH_ASSOC);
    $existingIndexes = array_column($indices, 'Key_name');

    if (!in_array('idx_notif_user_read', $existingIndexes)) {
        $db->exec("ALTER TABLE notifications ADD INDEX idx_notif_user_read (user_id, is_read)");
        echo "   + Added index idx_notif_user_read\n";
    }
    if (!in_array('idx_notif_user_cat', $existingIndexes)) {
        $db->exec("ALTER TABLE notifications ADD INDEX idx_notif_user_cat (user_id, category)");
        echo "   + Added index idx_notif_user_cat\n";
    }
    if (!in_array('idx_notif_user_created', $existingIndexes)) {
        $db->exec("ALTER TABLE notifications ADD INDEX idx_notif_user_created (user_id, created_at)");
        echo "   + Added index idx_notif_user_created\n";
    }

    // 2. Create notification_preferences table
    echo "2. Setting up notification_preferences table...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `notification_preferences` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `category` VARCHAR(50) NOT NULL,
            `in_app_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `browser_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `push_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `sound_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `reminder_minutes` INT NOT NULL DEFAULT 10,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_user_category` (`user_id`, `category`),
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table notification_preferences ready\n";

    // 3. Create scheduled_reminders table
    echo "3. Setting up scheduled_reminders table...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `scheduled_reminders` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `event_type` VARCHAR(50) NOT NULL,
            `event_id` INT NOT NULL,
            `recipient_user_id` INT NOT NULL,
            `scheduled_at` DATETIME NOT NULL,
            `status` ENUM('pending', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
            `sent_at` DATETIME NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_event_recipient_sched` (`event_type`, `event_id`, `recipient_user_id`, `scheduled_at`),
            INDEX `idx_reminders_status_time` (`status`, `scheduled_at`),
            FOREIGN KEY (`recipient_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table scheduled_reminders ready\n";

    // 4. Create push_subscriptions table
    echo "4. Setting up push_subscriptions table...\n";
    $db->exec("
        CREATE TABLE IF NOT EXISTS `push_subscriptions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `endpoint` TEXT NOT NULL,
            `p256dh` VARCHAR(255) NOT NULL,
            `auth` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_push_user` (`user_id`),
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "   + Table push_subscriptions ready\n";

    // 5. Seed default preferences for existing users if none exist
    echo "5. Initializing default notification preferences for existing users...\n";
    $users = $db->query("SELECT id FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $categories = ['classes', 'attendance', 'assignments', 'exams', 'system'];
    
    $insPref = $db->prepare("
        INSERT IGNORE INTO notification_preferences 
        (user_id, category, in_app_enabled, browser_enabled, push_enabled, sound_enabled, reminder_minutes) 
        VALUES (?, ?, 1, 1, 1, 1, 10)
    ");

    foreach ($users as $uid) {
        foreach ($categories as $cat) {
            $insPref->execute([$uid, $cat]);
        }
    }
    echo "   + Default preferences populated for " . count($users) . " users\n";

    echo "\nNotifications & Alarms System Migration Completed Successfully!\n";

} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
