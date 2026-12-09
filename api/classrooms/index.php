<?php
/**
 * API: Classrooms & GPS Geo-Fence Configuration Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->query("SELECT id, 
                               COALESCE(classroom_name, room_number) as classroom_name,
                               COALESCE(building_name, building) as building_name,
                               room_number, building, latitude, longitude,
                               COALESCE(allowed_radius, allowed_radius_meters, 50) as allowed_radius,
                               COALESCE(allowed_radius_meters, allowed_radius, 50) as allowed_radius_meters,
                               COALESCE(max_gps_accuracy, 100) as max_gps_accuracy,
                               COALESCE(status, 'active') as status,
                               created_at, updated_at
                        FROM classrooms 
                        ORDER BY building ASC, room_number ASC");
    jsonResponse(true, 'Classrooms retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if (!in_array($user['role_name'], ['Admin'])) {
        jsonResponse(false, 'Admin only.', [], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id          = (int)($input['id'] ?? 0);
    $name        = trim($input['classroom_name'] ?? ($input['room_number'] ?? ''));
    $building    = trim($input['building_name'] ?? ($input['building'] ?? ''));
    $lat         = (float)($input['latitude'] ?? 0);
    $lon         = (float)($input['longitude'] ?? 0);
    $radius      = max(10, (int)($input['allowed_radius'] ?? ($input['allowed_radius_meters'] ?? 50)));
    $maxAccuracy = max(10, (int)($input['max_gps_accuracy'] ?? 100));
    $status      = in_array($input['status'] ?? '', ['active', 'inactive']) ? $input['status'] : 'active';

    if (empty($name) || empty($building) || !$lat || !$lon) {
        jsonResponse(false, 'Classroom Name, Building Name, Latitude, and Longitude are required.', [], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare("UPDATE classrooms 
                              SET classroom_name = ?, room_number = ?, building_name = ?, building = ?, 
                                  latitude = ?, longitude = ?, allowed_radius = ?, allowed_radius_meters = ?, 
                                  max_gps_accuracy = ?, status = ? 
                              WHERE id = ?");
        $stmt->execute([$name, $name, $building, $building, $lat, $lon, $radius, $radius, $maxAccuracy, $status, $id]);
        jsonResponse(true, 'Classroom updated successfully.', ['id' => $id]);
    } else {
        $stmt = $db->prepare("INSERT INTO classrooms 
                              (classroom_name, room_number, building_name, building, latitude, longitude, allowed_radius, allowed_radius_meters, max_gps_accuracy, status) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $name, $building, $building, $lat, $lon, $radius, $radius, $maxAccuracy, $status]);
        jsonResponse(true, 'Classroom created successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    $db->prepare("DELETE FROM classrooms WHERE id = ?")->execute([$id]);
    jsonResponse(true, 'Classroom deleted.');
}
