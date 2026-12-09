<?php
/**
 * REST API: Timetable Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require __DIR__ . '/list.php';
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id = (int)($input['id'] ?? 0);
    if ($id > 0) {
        require __DIR__ . '/update.php';
    } else {
        require __DIR__ . '/create.php';
    }
} elseif ($method === 'DELETE') {
    require __DIR__ . '/delete.php';
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
