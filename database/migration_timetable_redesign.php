<?php
/**
 * Migration for Timetable Redesign
 * Adds `classes` table, `is_published`, `class_id`, and `staff_id` columns.
 */
require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
echo "Running timetable redesign migration...\n";

// 1. Create classes table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_dept (department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "1. classes table checked/created.\n";

// Insert default classes if empty
$classCount = (int)$db->query("SELECT COUNT(*) FROM classes")->fetchColumn();
if ($classCount === 0) {
    $db->exec("INSERT INTO classes (id, department_id, name, code) VALUES
        (1, 1, 'B.E Computer Science and Engineering', 'BE-CSE'),
        (2, 2, 'B.Tech Information Technology', 'BTECH-IT'),
        (3, 3, 'B.E Electronics and Communication Engineering', 'BE-ECE'),
        (4, 4, 'B.E Mechanical Engineering', 'BE-MECH')");
    echo "   Populated default classes.\n";
}

// 2. Add class_id to sections if missing
$secCols = $db->query("SHOW COLUMNS FROM sections LIKE 'class_id'")->fetchAll();
if (empty($secCols)) {
    $db->exec("ALTER TABLE sections ADD COLUMN class_id INT NULL AFTER department_id");
    echo "2. Added class_id to sections.\n";
}
// Sync class_id on sections based on department_id
$db->exec("UPDATE sections SET class_id = department_id WHERE class_id IS NULL OR class_id = 0");
echo "   Synced class_id in sections.\n";

// 3. Add columns to timetables if missing
$ttClassCol = $db->query("SHOW COLUMNS FROM timetables LIKE 'class_id'")->fetchAll();
if (empty($ttClassCol)) {
    $db->exec("ALTER TABLE timetables ADD COLUMN class_id INT NULL AFTER department_id");
    echo "3. Added class_id to timetables.\n";
}

$ttStaffCol = $db->query("SHOW COLUMNS FROM timetables LIKE 'staff_id'")->fetchAll();
if (empty($ttStaffCol)) {
    $db->exec("ALTER TABLE timetables ADD COLUMN staff_id INT NULL AFTER faculty_id");
    echo "4. Added staff_id to timetables.\n";
}

$ttPubCol = $db->query("SHOW COLUMNS FROM timetables LIKE 'is_published'")->fetchAll();
if (empty($ttPubCol)) {
    $db->exec("ALTER TABLE timetables ADD COLUMN is_published TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
    echo "5. Added is_published to timetables.\n";
}

// Sync timetables class_id and staff_id
$db->exec("UPDATE timetables t JOIN sections s ON t.section_id = s.id SET t.class_id = COALESCE(s.class_id, s.department_id), t.staff_id = t.faculty_id");
echo "6. Synced timetables class_id and staff_id.\n";

echo "Migration completed successfully!\n";
