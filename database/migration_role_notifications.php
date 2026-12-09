<?php
/**
 * Database Migration for Role-Based Notifications Redesign
 * Adds announcements table and updates notification schemas if needed.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "Running migration for role-based notifications...\n";

    // 1. Create announcements table if not exists
    $db->exec("
        CREATE TABLE IF NOT EXISTS announcements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_id INT NOT NULL,
            target_audience VARCHAR(50) NOT NULL,
            target_id INT NULL,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            category VARCHAR(50) DEFAULT 'announcements',
            priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
            target_url VARCHAR(255) NULL,
            recipient_count INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sender (sender_id),
            INDEX idx_audience (target_audience),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Table 'announcements' verified/created.\n";

    // 2. Ensure category column in notifications is VARCHAR(50) and has index
    $cols = array_column($db->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('recipient_role', $cols)) {
        // Optional helper column for fast indexing and auditing
        $db->exec("ALTER TABLE notifications ADD COLUMN recipient_role VARCHAR(50) NULL AFTER user_id");
        echo "Added 'recipient_role' column to notifications table.\n";
    }

    // Index on user_id, is_read, category for high performance queries
    $indices = array_column($db->query("SHOW INDEX FROM notifications")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
    if (!in_array('idx_user_read_cat', $indices)) {
        $db->exec("ALTER TABLE notifications ADD INDEX idx_user_read_cat (user_id, is_read, category)");
        echo "Added composite index 'idx_user_read_cat'.\n";
    }

    // Populate recipient_role for existing rows
    $db->exec("
        UPDATE notifications n
        JOIN users u ON n.user_id = u.id
        SET n.recipient_role = u.role_name
        WHERE n.recipient_role IS NULL OR n.recipient_role = ''
    ");
    echo "Populated recipient_role for existing notifications.\n";

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
    exit(1);
}
