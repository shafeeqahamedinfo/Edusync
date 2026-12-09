<?php
/**
 * API: Classroom Resources & Downloads
 * Methods: GET (list resources), POST (upload or link resource)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if (strcasecmp($roleName, 'Student') === 0) {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        $resources = ClassroomService::getResources($sessionId);
        jsonResponse(true, 'Resources retrieved.', [
            'resources' => $resources,
            'count'     => count($resources)
        ]);
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $code = (str_contains($msg, 'Access') || str_contains($msg, 'Approval') || str_contains($msg, 'required')) ? 403 : 400;
        jsonResponse(false, $msg, ['terminated' => ($code === 403)], $code);
    }
} else if ($method === 'POST') {
    if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
        jsonResponse(false, 'Only faculty can upload classroom resources.', [], 403);
    }

    $sessionId = (int)($_POST['session_id'] ?? 0);
    $title     = trim($_POST['title'] ?? '');
    $type      = trim($_POST['type'] ?? 'file');
    $url       = trim($_POST['url'] ?? '');
    $filePath  = null;

    if (!$sessionId || empty($title)) {
        jsonResponse(false, 'Session ID and Title are required.', [], 400);
    }

    try {
        if ($type === 'file' && isset($_FILES['resource_file']) && $_FILES['resource_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['resource_file'];
            $allowedExts = ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'zip'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExts)) {
                jsonResponse(false, 'Unsupported file type. Allowed: PDF, PPTX, DOCX, PNG, JPG, ZIP.', [], 400);
            }

            if ($file['size'] > 25 * 1024 * 1024) {
                jsonResponse(false, 'File size exceeds limit of 25MB.', [], 400);
            }

            $uploadDir = __DIR__ . '/../../uploads/classroom_resources/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $fileName = 'res_' . $sessionId . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '', basename($file['name']));
            $targetPath = $uploadDir . $fileName;

            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                throw new Exception('Failed to save uploaded file.');
            }

            $filePath = 'uploads/classroom_resources/' . $fileName;
        }

        $res = ClassroomService::addResource($sessionId, $userId, $title, $type, $filePath, $url);
        jsonResponse(true, 'Resource added successfully.', $res);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
