<?php
/**
 * EduSync 2.0 API: Early Warning Alerts & Follow-Ups
 * - GET: Retrieve active/filtered early warning alerts
 * - POST: Update alert status ('Reviewed', 'Follow-up Required', 'Resolved') and record follow-ups
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AcademicIntelligenceService.php';

$user = requireAuth();
$role = $user['role_name'] ?? '';
$db = getDBConnection();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $status    = $_GET['status'] ?? null;
        $severity  = $_GET['severity'] ?? null;
        $ruleCode  = $_GET['rule_code'] ?? null;
        $studentId = !empty($_GET['student_id']) ? (int)$_GET['student_id'] : null;
        $subjectId = !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null;

        $sql = "SELECT a.*, s.name as student_name, s.register_number, d.code as department_code, sec.name as section_name,
                       sub.subject_code, sub.subject_name,
                       u.username as reviewed_by_name,
                       (SELECT COUNT(*) FROM academic_followups WHERE alert_id = a.id) as followups_count
                FROM academic_alerts a
                JOIN students s ON a.student_id = s.id
                JOIN departments d ON s.department_id = d.id
                JOIN sections sec ON s.section_id = sec.id
                LEFT JOIN subjects sub ON a.subject_id = sub.id
                LEFT JOIN users u ON a.last_reviewed_by = u.id
                WHERE 1=1";
        $params = [];

        // Role restriction
        if ($role === 'Student') {
            $myStudentId = (int)($user['student_id'] ?? 0);
            $sql .= " AND a.student_id = ?";
            $params[] = $myStudentId;
        } elseif ($role === 'Faculty') {
            $facultyId = (int)($user['faculty_id'] ?? 0);
            $authStmt = $db->prepare("SELECT DISTINCT subject_id, section_id FROM faculty_subjects WHERE faculty_id = ?");
            $authStmt->execute([$facultyId]);
            $authRows = $authStmt->fetchAll();
            $authSubIds = array_column($authRows, 'subject_id');
            $authSecIds = array_column($authRows, 'section_id');

            if (!empty($authSubIds) && !empty($authSecIds)) {
                $subPl = implode(',', array_fill(0, count($authSubIds), '?'));
                $secPl = implode(',', array_fill(0, count($authSecIds), '?'));
                $sql .= " AND (a.subject_id IN ($subPl) OR (a.subject_id IS NULL AND s.section_id IN ($secPl)))";
                $params = array_merge($params, $authSubIds, $authSecIds);
            }
        }

        if ($status) {
            $sql .= " AND a.status = ?";
            $params[] = $status;
        }
        if ($severity) {
            $sql .= " AND a.severity = ?";
            $params[] = $severity;
        }
        if ($ruleCode) {
            $sql .= " AND a.rule_code = ?";
            $params[] = $ruleCode;
        }
        if ($studentId && $role !== 'Student') {
            $sql .= " AND a.student_id = ?";
            $params[] = $studentId;
        }
        if ($subjectId) {
            $sql .= " AND a.subject_id = ?";
            $params[] = $subjectId;
        }

        $sql .= " ORDER BY FIELD(a.severity, 'critical', 'high', 'medium', 'low'), a.created_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $alerts = $stmt->fetchAll();

        // Also fetch follow-ups history if requesting details for a specific student or alert
        $followups = [];
        if ($studentId || !empty($_GET['alert_id'])) {
            $fSql = "SELECT fu.*, u.username as recorded_by_name, f.name as faculty_name 
                     FROM academic_followups fu
                     JOIN users u ON fu.recorded_by_user_id = u.id
                     LEFT JOIN faculty f ON fu.faculty_id = f.id
                     WHERE " . (!empty($_GET['alert_id']) ? "fu.alert_id = ?" : "fu.student_id = ?") . "
                     ORDER BY fu.created_at DESC";
            $fStmt = $db->prepare($fSql);
            $fStmt->execute([!empty($_GET['alert_id']) ? (int)$_GET['alert_id'] : $studentId]);
            $followups = $fStmt->fetchAll();
        }

        jsonResponse(true, 'Academic Early Warning Alerts', [
            'alerts' => $alerts,
            'followups' => $followups,
            'total_count' => count($alerts)
        ]);

    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 500);
    }

} elseif ($method === 'POST') {
    // Only Admin and Faculty can modify alert statuses or record follow-ups
    if ($role !== 'Admin' && $role !== 'Faculty') {
        jsonResponse(false, 'Forbidden. Faculty or Admin privileges required.', [], 403);
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?? $_POST;

    $action = $input['action'] ?? 'update_status';

    try {
        if ($action === 'update_status') {
            $alertId   = (int)($input['alert_id'] ?? 0);
            $newStatus = trim($input['status'] ?? '');
            $notes     = trim($input['notes'] ?? '');

            if (!$alertId || empty($newStatus)) {
                jsonResponse(false, 'Alert ID and valid status are required.', [], 400);
            }

            AcademicIntelligenceService::updateAlertStatus($alertId, $newStatus, (int)$user['id'], $notes);
            jsonResponse(true, "Alert status successfully updated to '{$newStatus}'.", [
                'alert_id' => $alertId,
                'status' => $newStatus
            ]);

        } elseif ($action === 'record_followup') {
            $studentId     = (int)($input['student_id'] ?? 0);
            $alertId       = !empty($input['alert_id']) ? (int)$input['alert_id'] : null;
            $actionType    = trim($input['action_type'] ?? 'counseling');
            $notes         = trim($input['notes'] ?? '');
            $supportAction = trim($input['support_action_taken'] ?? '');
            $newAlertStatus= !empty($input['new_status']) ? trim($input['new_status']) : null;

            if (!$studentId || empty($notes)) {
                jsonResponse(false, 'Student ID and follow-up notes are required.', [], 400);
            }

            $facultyId = ($role === 'Faculty') ? (int)($user['faculty_id'] ?? 0) : null;

            AcademicIntelligenceService::recordFollowup(
                $studentId,
                $alertId,
                $facultyId,
                (int)$user['id'],
                $actionType,
                $notes,
                $supportAction,
                $newAlertStatus
            );

            jsonResponse(true, 'Academic follow-up note and support action recorded successfully.');

        } elseif ($action === 're_evaluate') {
            // Trigger early warning rules evaluation
            $generated = AcademicIntelligenceService::evaluateEarlyWarningRules();
            jsonResponse(true, 'Early warning rules re-evaluated successfully.', [
                'total_alerts' => count($generated)
            ]);

        } else {
            jsonResponse(false, 'Invalid action specified.', [], 400);
        }

    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 500);
    }

} else {
    jsonResponse(false, 'Method not allowed', [], 405);
}
