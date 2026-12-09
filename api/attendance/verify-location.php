<?php
/**
 * API: Verify GPS Location Coordinates against Classroom Geo-Fence
 * Endpoint: /api/attendance/verify-location.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Student');

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$sessionIdentifier = $input['session_id'] ?? ($input['session_code'] ?? null);
$latitude  = isset($input['latitude']) ? (float)$input['latitude'] : null;
$longitude = isset($input['longitude']) ? (float)$input['longitude'] : null;
$accuracy  = isset($input['accuracy']) ? (float)$input['accuracy'] : (isset($input['gps_accuracy']) ? (float)$input['gps_accuracy'] : null);

if (empty($sessionIdentifier)) {
    jsonResponse(false, 'Session identifier is required.', [], 400);
}

if ($latitude === null || $longitude === null) {
    jsonResponse(false, 'Location permission is required for attendance verification.', [], 400);
}

try {
    $result = AttendanceService::verifyLocation($sessionIdentifier, $latitude, $longitude, $accuracy);
    if ($result['valid']) {
        jsonResponse(true, $result['message'], $result);
    } else {
        jsonResponse(false, $result['message'], $result, 400);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
