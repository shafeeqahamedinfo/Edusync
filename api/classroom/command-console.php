<?php
/**
 * API: Class Command Console (Faculty / HOD)
 * GET  ?timetable_id=...          -> Load Command Console data for timetable period
 * POST action=start_physical      -> Start Physical Class (QR + 4-Digit PIN + GPS)
 * POST action=create_live         -> Create Live Classroom Session (6-Digit PIN + GPS + Monitoring)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomCommandService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAnyRole(['Faculty', 'Admin']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $timetableId = (int)($_GET['timetable_id'] ?? 0);
    if (!$timetableId) {
        jsonResponse(false, 'Timetable ID is required.', [], 400);
    }
    try {
        $data = LiveClassroomCommandService::getCommandConsoleData($timetableId, $user, $_GET['date'] ?? null);
        jsonResponse(true, 'Command console data loaded.', $data);
    } catch (Exception $e) {
        $code = stripos($e->getMessage(), 'Unauthorized') !== false ? 403 : 400;
        jsonResponse(false, $e->getMessage(), [], $code);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$action = trim((string)($input['action'] ?? ''));
$timetableId = (int)($input['timetable_id'] ?? 0);
if (!$timetableId) {
    jsonResponse(false, 'Timetable ID is required.', [], 400);
}

try {
    if ($action === 'start_physical') {
        $res = LiveClassroomCommandService::startPhysicalClass($timetableId, $user, $input['session_date'] ?? null);
        jsonResponse(true, 'Physical class started with dynamic QR and 4-digit PIN.', $res);
    } elseif ($action === 'create_live') {
        $res = LiveClassroomCommandService::createLiveClassroom($timetableId, $user, $input);
        jsonResponse(true, 'Live classroom session created and activated.', $res);
    } else {
        jsonResponse(false, 'Invalid command console action.', [], 400);
    }
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Unauthorized') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
