<?php
/**
 * API: Upload Study Material (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$title        = trim($_POST['title'] ?? '');
$subjectId    = (int)($_POST['subject_id'] ?? 0);
$departmentId = (int)($_POST['department_id'] ?? $user['profile']['department_id'] ?? 1);
$semesterId   = (int)($_POST['semester_id'] ?? 5);
$unitNumber   = (int)($_POST['unit_number'] ?? 1);
$description  = trim($_POST['description'] ?? '');

if (empty($title) || !$subjectId) {
    jsonResponse(false, 'Title and Subject are required.', [], 400);
}

$uploadedFile = $_FILES['material_file'] ?? null;
if (!$uploadedFile || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(false, 'Please upload a valid document file (PDF, PPT, DOC, Images, ZIP).', [], 400);
}

$dir = __DIR__ . '/../../uploads/materials/';
if (!is_dir($dir)) mkdir($dir, 0777, true);

$origName = basename($uploadedFile['name']);
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
$allowed = ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'zip'];

if (!in_array($ext, $allowed)) {
    jsonResponse(false, 'Unsupported file format. Allowed: PDF, PPT, DOC, Images, ZIP.', [], 400);
}

$safeName = 'mat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$target = $dir . $safeName;

if (move_uploaded_file($uploadedFile['tmp_name'], $target)) {
    $filePath = 'uploads/materials/' . $safeName;
    $fileSize = (int)$uploadedFile['size'];

    try {
        $db = getDBConnection();
        $stmt = $db->prepare("INSERT INTO study_materials 
            (faculty_id, department_id, semester_id, subject_id, unit_number, title, description, file_path, file_type, file_size, uploaded_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$facultyId, $departmentId, $semesterId, $subjectId, $unitNumber, $title, $description, $filePath, $ext, $fileSize]);

        logAudit($user['id'], 'UPLOAD_MATERIAL', 'study_materials', (int)$db->lastInsertId(), "Uploaded study material: $title");

        jsonResponse(true, 'Study material uploaded successfully.');
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 500);
    }
} else {
    jsonResponse(false, 'Failed to store uploaded material file.', [], 500);
}
