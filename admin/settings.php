<?php
/**
 * EduSync Admin: System Settings & Audit Logs
 */
$pageTitle = 'System Settings & Audit Controls';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$settings = $db->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$auditLogs = $db->query("SELECT a.*, u.username FROM audit_logs a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT 15")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">System Settings & Controls</h2>
        <p class="text-muted mb-0">Platform security thresholds, QR rotation policy, and audit trails.</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-sliders me-2 text-primary"></i>Global Platform Policies</h5>
            <form id="settingsForm" onsubmit="saveSettings(event)">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Institute Name</label>
                    <input type="text" class="form-control" name="institute_name" value="<?= htmlspecialchars($settings['institute_name'] ?? 'EduSync Institute of Advanced Technology') ?>" required>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold">Active Academic Year</label>
                        <input type="text" class="form-control" name="academic_year" value="<?= htmlspecialchars($settings['academic_year'] ?? '2026-2027') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">Current Running Semester</label>
                        <input type="number" class="form-control" name="current_semester" value="<?= htmlspecialchars($settings['current_semester'] ?? '5') ?>" min="1" max="8" required>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold">Default QR Rotation Expiry</label>
                        <select class="form-select" name="qr_default_expiration">
                            <option value="30" <?= (($settings['qr_default_expiration'] ?? '60') == '30') ? 'selected' : '' ?>>30 Seconds (Strict)</option>
                            <option value="60" <?= (($settings['qr_default_expiration'] ?? '60') == '60') ? 'selected' : '' ?>>60 Seconds (Recommended)</option>
                            <option value="120" <?= (($settings['qr_default_expiration'] ?? '60') == '120') ? 'selected' : '' ?>>120 Seconds (Relaxed)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">Geo-Fence Default Radius</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="geofence_default_radius" value="<?= htmlspecialchars($settings['geofence_default_radius'] ?? '80') ?>" min="20" max="300">
                            <span class="input-group-text">m</span>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold">Attendance Eligibility Threshold</label>
                    <div class="input-group">
                        <input type="number" class="form-control" name="attendance_threshold" value="<?= htmlspecialchars($settings['attendance_threshold'] ?? '75') ?>" min="50" max="100">
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="form-text small text-muted">Students below this percentage are automatically flagged for attendance shortage.</div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Configuration</button>
            </form>
        </div>
    </div>

    <!-- Security & Audit Log Feed -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-shield-check me-2 text-success"></i>System Audit Trail</h5>
            <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                <table class="table-custom mb-0 small">
                    <thead>
                        <tr>
                            <th>Action</th>
                            <th>User</th>
                            <th>Details</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($auditLogs)): ?>
                            <tr><td colspan="4" class="text-center py-3 text-muted">No audit logs recorded</td></tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border font-mono"><?= htmlspecialchars($log['action']) ?></span></td>
                                    <td><small class="fw-semibold text-dark"><?= htmlspecialchars($log['username'] ?? 'System') ?></small></td>
                                    <td><small class="text-muted"><?= htmlspecialchars($log['details'] ?? '') ?></small></td>
                                    <td><small class="text-muted font-mono" style="font-size:0.72rem;"><?= date('M d, H:i:s', strtotime($log['created_at'])) ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
async function saveSettings(e) {
    e.preventDefault();
    const form = document.getElementById('settingsForm');
    const formData = new FormData(form);
    const obj = {};
    formData.forEach((v, k) => obj[k] = v);

    const res = await EduSync.api('/edu/api/settings/index.php', 'POST', obj);
    if (res.success) {
        EduSync.toast('Settings updated successfully.', 'success');
    } else {
        EduSync.toast(res.message || 'Error updating settings', 'danger');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
