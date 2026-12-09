<?php
/**
 * API: Class Working Periods & Lunch Break Configuration
 * Method: GET / POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC");
    $periods = $stmt->fetchAll();
    jsonResponse(true, 'Configured working periods retrieved.', $periods);
} elseif ($method === 'POST') {
    if ($user['role_name'] !== 'Admin') {
        jsonResponse(false, 'Unauthorized. Admin permission required to configure periods.', [], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $periodsList = $input['periods'] ?? [];

    if (empty($periodsList) && isset($input['period_number'])) {
        $periodsList = [$input];
    }

    if (empty($periodsList)) {
        jsonResponse(false, 'No period configurations provided.', [], 400);
    }

    $updateStmt = $db->prepare("INSERT INTO timetable_periods (period_number, period_name, start_time, end_time, is_break) 
                                VALUES (?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE 
                                period_name = VALUES(period_name),
                                start_time = VALUES(start_time),
                                end_time = VALUES(end_time),
                                is_break = VALUES(is_break)");

    foreach ($periodsList as $p) {
        $pNum   = (int)($p['period_number'] ?? 0);
        $pName  = trim($p['period_name'] ?? ('Period ' . $pNum));
        $sTime  = trim($p['start_time'] ?? '');
        $eTime  = trim($p['end_time'] ?? '');
        $isBrk  = !empty($p['is_break']) ? 1 : 0;

        if ($pNum > 0 && !empty($sTime) && !empty($eTime)) {
            $updateStmt->execute([$pNum, $pName, $sTime, $eTime, $isBrk]);
        }
    }

    logAudit((int)$user['id'], 'CONFIG_TIMETABLE_PERIODS', 'timetable_periods', null, "Updated timetable working periods configuration");

    $all = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC")->fetchAll();
    jsonResponse(true, 'Class periods and break schedule updated successfully.', $all);
}
