<?php
/**
 * API: List Class Timetable Summaries (Admin)
 * Returns class/section breakdown with period counts, published status, and metadata
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Admin');
$db = getDBConnection();

$deptFilter = !empty($_GET['department_id']) ? (int)$_GET['department_id'] : 0;
$semFilter  = !empty($_GET['semester_id']) ? (int)$_GET['semester_id'] : 0;
$yearFilter = !empty($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : 0;
$search     = !empty($_GET['search']) ? trim($_GET['search']) : '';

$sql = "SELECT s.id as section_id,
               s.name as section_name,
               d.id as department_id,
               d.name as department_name,
               d.code as department_code,
               sem.id as semester_id,
               sem.semester_name,
               sem.semester_number,
               ay.id as academic_year_id,
               ay.year_name as academic_year_name,
               COALESCE(c.id, s.department_id) as class_id,
               COALESCE(c.name, CONCAT('B.E ', d.name)) as class_name,
               COUNT(t.id) as total_periods,
               SUM(CASE WHEN t.status != 'cancelled' THEN 1 ELSE 0 END) as active_periods,
               COALESCE(MIN(t.is_published), 1) as is_published,
               MAX(t.updated_at) as last_updated
        FROM sections s
        JOIN departments d ON s.department_id = d.id
        JOIN semesters sem ON s.semester_id = sem.id
        JOIN academic_years ay ON s.academic_year_id = ay.id
        LEFT JOIN classes c ON (s.class_id = c.id OR s.department_id = c.department_id)
        LEFT JOIN timetables t ON s.id = t.section_id AND t.status != 'cancelled'
        WHERE 1=1";

$params = [];
if ($deptFilter > 0) {
    $sql .= " AND s.department_id = ?";
    $params[] = $deptFilter;
}
if ($semFilter > 0) {
    $sql .= " AND s.semester_id = ?";
    $params[] = $semFilter;
}
if ($yearFilter > 0) {
    $sql .= " AND s.academic_year_id = ?";
    $params[] = $yearFilter;
}
if (!empty($search)) {
    $sql .= " AND (s.name LIKE ? OR d.name LIKE ? OR d.code LIKE ? OR c.name LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " GROUP BY s.id ORDER BY d.name ASC, sem.semester_number ASC, s.name ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, 'Class timetables retrieved.', $classes);
