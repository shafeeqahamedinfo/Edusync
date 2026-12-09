<?php
/**
 * EduSync 2.0 API: Early Warning Alert Rules Configuration (Admin)
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Admin');
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $rules = $db->query("SELECT * FROM academic_alert_rules ORDER BY category, rule_name")->fetchAll();
        jsonResponse(true, 'Configurable Early Warning Rules', $rules);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 500);
    }
} elseif ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?? $_POST;

    $ruleId = (int)($input['rule_id'] ?? 0);
    $thresholdValue = (float)($input['threshold_value'] ?? 0);
    $severity = trim($input['severity'] ?? 'medium');
    $recommendedAction = trim($input['recommended_action'] ?? '');
    $isActive = isset($input['is_active']) ? (int)$input['is_active'] : 1;

    if (!$ruleId) {
        jsonResponse(false, 'Rule ID is required.', [], 400);
    }

    try {
        $stmt = $db->prepare("UPDATE academic_alert_rules 
            SET threshold_value = ?, severity = ?, recommended_action = ?, is_active = ?, updated_at = NOW()
            WHERE id = ?");
        $stmt->execute([$thresholdValue, $severity, $recommendedAction, $isActive, $ruleId]);

        logAudit($user['id'], 'UPDATE_ALERT_RULE', 'academic_alert_rules', $ruleId, "Updated rule #$ruleId: threshold=$thresholdValue, severity=$severity");
        jsonResponse(true, 'Alert rule configuration updated successfully.');
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 500);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
