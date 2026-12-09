<?php
/**
 * API: Timetable-Based Next Period or Daily Class Summary
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomCommandService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$facultyId = (int)($_GET['faculty_id'] ?? $user['faculty_id'] ?? 0);
if (!$facultyId) {
    jsonResponse(false, 'Faculty profile is required.', [], 400);
}

try {
    $data = LiveClassroomCommandService::getNextPeriodOrDailySummary($facultyId, $_GET['date'] ?? null);
    jsonResponse(true, 'Timetable schedule status retrieved.', $data);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
