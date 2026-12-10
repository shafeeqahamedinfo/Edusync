<?php
/**
 * EduSync Global Layout Footer + Mobile App Bottom Navigation Bar & Action Sheets
 */
$fUser = getCurrentUser();
$fRole = $fUser['role_name'] ?? '';
$fRolePath = strtolower($fRole);
$fCurrent = basename($_SERVER['PHP_SELF']);
$fHomeHref = APP_BASE_PATH . "/{$fRolePath}/dashboard.php";
$fProfileHref = ($fRole === 'Student')
    ? APP_BASE_PATH . '/student/profile.php'
    : (($fRole === 'Admin') ? APP_BASE_PATH . '/admin/settings.php' : APP_BASE_PATH . '/faculty/profile.php');
?>
<?php if (isLoggedIn()): ?>
        </main>
        <footer class="py-3 px-4 bg-white border-top text-center text-muted small">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <div>&copy; 2026 <strong>EduSync</strong> &bull; Integrated Smart Academic Management System</div>
                <div class="d-flex gap-3">
                    <span class="text-success"><i class="bi bi-shield-check me-1"></i>Secure GPS &amp; Dynamic QR</span>
                    <span>Version 2.4.0</span>
                </div>
            </div>
        </footer>
    </div>
</div>

<!-- Inline Critical Mobile Bottom Nav & Scroll-Top Styles (cache-proof) -->
<style>
a.btn { text-decoration: none !important; }
.mobile-bottom-nav { display: none; }
.mobile-scroll-top { display: none; }
@media (max-width: 991.98px) {
    .mobile-bottom-nav {
        position: fixed !important;
        left: 0; right: 0; bottom: 0;
        z-index: 1010;
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        background: rgba(255, 255, 255, 0.97);
        border-top: 1px solid #e2e8f0;
        padding: 6px 8px calc(6px + env(safe-area-inset-bottom));
        box-shadow: 0 -4px 20px rgba(15, 23, 42, 0.08);
    }
    [data-theme="dark"] .mobile-bottom-nav {
        background: rgba(15, 23, 42, 0.97);
        border-top-color: #1e293b;
    }
    .mobile-bottom-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 2px;
        padding: 6px 4px;
        border-radius: 10px;
        text-decoration: none !important;
        border: none !important;
        background: transparent;
        color: #64748b;
        font-size: 0.72rem;
        font-weight: 600;
        cursor: pointer;
    }
    .mobile-bottom-item i { font-size: 1.2rem; line-height: 1; }
    .mobile-bottom-item.active { color: #1d4ed8; background: #eff6ff; }
    [data-theme="dark"] .mobile-bottom-item.active { color: #60a5fa; background: rgba(37, 99, 235, 0.18); }
    .mobile-scroll-top {
        position: fixed;
        right: 14px;
        bottom: calc(78px + env(safe-area-inset-bottom));
        z-index: 1008;
        width: 42px; height: 42px;
        border-radius: 50%;
        border: none;
        background: #1d4ed8;
        color: #ffffff;
        align-items: center;
        justify-content: center;
        box-shadow: 0 6px 18px rgba(29, 78, 216, 0.35);
        cursor: pointer;
    }
    .mobile-scroll-top.visible { display: flex !important; }
    .app-sidebar.show-sidebar {
        transform: translateX(0) !important;
        z-index: 1065 !important;
    }
    .sidebar-backdrop.active {
        z-index: 1060 !important;
    }
    .app-main { padding-bottom: calc(74px + env(safe-area-inset-bottom)); }
}
.mobile-app-tile {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    text-align: center; gap: 6px; padding: 12px 8px; border-radius: 14px;
    border: 1px solid #e2e8f0; background: #f8fafc; color: #0f172a;
    text-decoration: none; font-size: 0.78rem; font-weight: 600;
}
.mobile-app-tile i { font-size: 1.4rem; }
[data-theme="dark"] .mobile-app-tile { background: #1e293b; border-color: #334155; color: #f8fafc; }
</style>

<!-- Mobile Scroll-To-Top Floating Button -->
<button type="button" class="mobile-scroll-top" id="mobileScrollTopBtn" aria-label="Scroll to top">
    <i class="bi bi-arrow-up"></i>
</button>

<!-- Mobile Fixed 4-Tab Bottom Navigation Bar -->
<nav class="mobile-bottom-nav d-lg-none" aria-label="Mobile Navigation">
    <a href="<?= $fHomeHref ?>" class="mobile-bottom-item <?= ($fCurrent === 'dashboard.php') ? 'active' : '' ?>">
        <i class="bi bi-house-door-fill"></i>
        <span>Home</span>
    </a>
    <button type="button" class="mobile-bottom-item" data-bs-toggle="modal" data-bs-target="#mobileAppsModal">
        <i class="bi bi-grid-fill"></i>
        <span>Apps</span>
    </button>
    <a href="<?= $fProfileHref ?>" class="mobile-bottom-item <?= ($fCurrent === 'profile.php' || $fCurrent === 'settings.php') ? 'active' : '' ?>">
        <i class="bi bi-person-circle"></i>
        <span>Profile</span>
    </a>
    <button type="button" class="mobile-bottom-item" data-bs-toggle="modal" data-bs-target="#mobileMoreModal">
        <i class="bi bi-three-dots"></i>
        <span>More</span>
    </button>
</nav>

<!-- Role-Specific Mobile Apps Launcher Modal -->
<div class="modal fade" id="mobileAppsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-grid-fill text-primary me-2"></i>EduSync <?= htmlspecialchars($fRole) ?> Apps</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-3">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" id="mobileAppSearch" placeholder="Quick filter apps...">
                </div>
                <div class="row g-2" id="mobileAppsGrid">
                    <?php if ($fRole === 'Student'): ?>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="mobile-app-tile"><i class="bi bi-grid-1x2-fill text-primary"></i><span>Dashboard</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/profile.php" class="mobile-app-tile"><i class="bi bi-person-badge-fill text-secondary"></i><span>My Profile</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/mentor.php" class="mobile-app-tile"><i class="bi bi-person-heart text-danger"></i><span>Mentor &amp; Mentee</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/timetable.php" class="mobile-app-tile"><i class="bi bi-calendar3 text-primary"></i><span>Timetable</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="mobile-app-tile"><i class="bi bi-qr-code-scan text-primary"></i><span>Scan QR (GPS)</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/attendance.php" class="mobile-app-tile"><i class="bi bi-check2-circle text-success"></i><span>My Attendance</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="mobile-app-tile"><i class="bi bi-box-arrow-in-right text-info"></i><span>Join Class</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/classroom.php" class="mobile-app-tile"><i class="bi bi-easel-fill text-primary"></i><span>Live Slides</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/feedback.php" class="mobile-app-tile"><i class="bi bi-star-fill text-warning"></i><span>Feedback</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/assignments.php" class="mobile-app-tile"><i class="bi bi-journal-check text-info"></i><span>Assignments</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/materials.php" class="mobile-app-tile"><i class="bi bi-journal-arrow-down text-warning"></i><span>Study Materials</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/marks.php" class="mobile-app-tile"><i class="bi bi-award-fill text-success"></i><span>Internal Marks</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/student/performance.php" class="mobile-app-tile"><i class="bi bi-speedometer2 text-primary"></i><span>Analytics</span></a></div>
                    <?php elseif ($fRole === 'Faculty'): ?>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="mobile-app-tile"><i class="bi bi-grid-1x2-fill text-primary"></i><span>Dashboard</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/timetable.php" class="mobile-app-tile"><i class="bi bi-calendar-week-fill text-success"></i><span>Timetable</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="mobile-app-tile"><i class="bi bi-person-heart text-danger"></i><span>Mentor &amp; Mentee</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/bookings.php" class="mobile-app-tile"><i class="bi bi-building-check text-info"></i><span>Room Booking</span></a></div>
                        <?php
                        require_once __DIR__ . '/../services/ClassroomBookingAuthorityService.php';
                        if (ClassroomBookingAuthorityService::isDesignatedApprover((int)($fUser['faculty_id'] ?? 0))):
                        ?>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/booking-approvals.php" class="mobile-app-tile"><i class="bi bi-shield-check text-warning"></i><span>Approvals</span></a></div>
                        <?php endif; ?>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" class="mobile-app-tile"><i class="bi bi-calendar2-check-fill text-primary"></i><span>Period Att.</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/start-attendance.php" class="mobile-app-tile"><i class="bi bi-qr-code text-success"></i><span>Live QR/PIN</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/presentation.php" class="mobile-app-tile"><i class="bi bi-file-slides-fill text-primary"></i><span>Presentations</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php" class="mobile-app-tile"><i class="bi bi-broadcast-pin text-danger"></i><span>Live Class</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/questions.php" class="mobile-app-tile"><i class="bi bi-question-circle-fill text-info"></i><span>Live Questions</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/polls.php" class="mobile-app-tile"><i class="bi bi-pie-chart-fill text-warning"></i><span>Live Polls</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/assignments.php" class="mobile-app-tile"><i class="bi bi-file-earmark-text-fill text-primary"></i><span>Assignments</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/materials.php" class="mobile-app-tile"><i class="bi bi-cloud-arrow-up-fill text-warning"></i><span>Materials</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/marks.php" class="mobile-app-tile"><i class="bi bi-pencil-square text-info"></i><span>Enter Marks</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/academic-reports.php" class="mobile-app-tile"><i class="bi bi-file-earmark-bar-graph-fill text-success"></i><span>Course Reports</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/faculty/reports.php" class="mobile-app-tile"><i class="bi bi-clock-history text-secondary"></i><span>Registers</span></a></div>
                    <?php elseif ($fRole === 'Admin'): ?>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/dashboard.php" class="mobile-app-tile"><i class="bi bi-grid-1x2-fill text-primary"></i><span>Dashboard</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/departments.php" class="mobile-app-tile"><i class="bi bi-diagram-3-fill text-info"></i><span>Departments</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/sections.php" class="mobile-app-tile"><i class="bi bi-collection-fill text-primary"></i><span>Sections</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/subjects.php" class="mobile-app-tile"><i class="bi bi-journal-bookmark-fill text-success"></i><span>Subjects</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/classrooms.php" class="mobile-app-tile"><i class="bi bi-geo-alt-fill text-danger"></i><span>Classrooms</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/bookings.php" class="mobile-app-tile"><i class="bi bi-building-gear text-warning"></i><span>Room Bookings</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/timetable.php" class="mobile-app-tile"><i class="bi bi-calendar-week-fill text-primary"></i><span>Timetables</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/faculty.php" class="mobile-app-tile"><i class="bi bi-person-video3 text-info"></i><span>Faculty</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/students.php" class="mobile-app-tile"><i class="bi bi-people-fill text-primary"></i><span>Students</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/mentors.php" class="mobile-app-tile"><i class="bi bi-person-heart text-danger"></i><span>Mentors</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/attendance.php" class="mobile-app-tile"><i class="bi bi-qr-code-scan text-success"></i><span>Attendance</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/presentations.php" class="mobile-app-tile"><i class="bi bi-easel2-fill text-info"></i><span>Presentations</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/assignments.php" class="mobile-app-tile"><i class="bi bi-file-earmark-check-fill text-primary"></i><span>Assignments</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/materials.php" class="mobile-app-tile"><i class="bi bi-folder-fill text-warning"></i><span>Materials</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/marks.php" class="mobile-app-tile"><i class="bi bi-award-fill text-success"></i><span>Internal Marks</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/academic-reports.php" class="mobile-app-tile"><i class="bi bi-file-earmark-bar-graph-fill text-primary"></i><span>Acad. Reports</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/reports.php" class="mobile-app-tile"><i class="bi bi-clock-history text-secondary"></i><span>Registers</span></a></div>
                        <div class="col-4 app-tile-col"><a href="<?= APP_BASE_PATH ?>/admin/settings.php" class="mobile-app-tile"><i class="bi bi-gear-fill text-secondary"></i><span>Settings</span></a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Mobile More Action Sheet -->
<div class="modal fade" id="mobileMoreModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-sliders text-primary me-2"></i>Quick Controls &amp; Account</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-2">
                <div class="list-group list-group-flush">
                    <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3" id="mobileSheetDrawerBtn" data-bs-dismiss="modal">
                        <span><i class="bi bi-layout-sidebar text-primary me-2"></i>Open Full Sidebar Menu</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </button>
                    <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3" id="mobileSheetThemeBtn">
                        <span><i class="bi bi-moon-stars text-warning me-2"></i>Switch Light / Dark Mode</span>
                        <span class="badge bg-primary-subtle text-primary" id="mobileSheetThemeLabel">Toggle</span>
                    </button>
                    <a href="<?= $fProfileHref ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                        <span><i class="bi bi-person-circle text-info me-2"></i>My Profile &amp; Account</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?= APP_BASE_PATH ?>/logout.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 text-danger fw-semibold">
                        <span><i class="bi bi-box-arrow-right me-2"></i>Sign Out</span>
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bootstrap 5 Bundle JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php if (($currentUser['role_name'] ?? '') === 'Student'): ?>
<!-- Early Logout Restricted Modal (15-Minute Student Exit Restriction) -->
<div class="modal fade" id="earlyExitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-dark text-white rounded-top-4">
                <h5 class="modal-title fw-bold text-white"><i class="bi bi-shield-lock-fill text-warning me-2"></i>Early Logout Restricted</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="small text-muted mb-3">
                    You must remain logged in for at least <strong id="eeMinMinutesTxt">15 minutes</strong> after login. To exit earlier, request a 4-digit authorization PIN from your assigned mentor.
                </p>
                <div id="eeAlertBox" class="mb-3"></div>
                <div class="bg-light border rounded-3 p-3 mb-3 small">
                    <div class="row g-2">
                        <div class="col-6"><span class="text-muted d-block">Login Time</span><strong class="font-mono" id="eeLoginTime">--:--</strong></div>
                        <div class="col-6"><span class="text-muted d-block">Required Minimum</span><strong id="eeMinDuration">15 minutes</strong></div>
                        <div class="col-6"><span class="text-muted d-block">Remaining Time</span><strong class="font-mono text-danger" id="eeRemainingTime">--:--</strong></div>
                        <div class="col-6"><span class="text-muted d-block">Assigned Mentor</span><strong id="eeMentorName">Checking...</strong></div>
                    </div>
                    <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                        <span class="text-muted">Request Status:</span>
                        <span class="badge bg-warning text-dark" id="eeRequestStatus">NOT_REQUESTED</span>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-primary btn-sm flex-fill fw-semibold" onclick="showEarlyExitSection('eeRequestBox')">
                        <i class="bi bi-send-fill me-1"></i>Request Mentor PIN
                    </button>
                    <button type="button" class="btn btn-success btn-sm flex-fill fw-semibold" onclick="showEarlyExitSection('eePinBox')">
                        <i class="bi bi-key-fill me-1"></i>Enter 4-Digit PIN
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="refreshEarlyExitState()">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>

                <!-- Request Mentor PIN Composer -->
                <div id="eeRequestBox" class="border rounded-3 p-3 mb-3 d-none">
                    <label class="form-label small fw-bold">Message to Assigned Mentor</label>
                    <textarea id="eeRequestMessage" class="form-control form-control-sm mb-2" rows="3">Dear Mentor, I need to log out of my EduSync account before completing the required 15-minute login duration. Please generate a 4-digit early logout authorization PIN.</textarea>
                    <button type="button" class="btn btn-primary btn-sm w-100 fw-semibold" onclick="submitEarlyExitRequest()">Send Request to Mentor</button>
                </div>

                <!-- Private Mentor Messages -->
                <div id="eeMessagesBox" class="border rounded-3 p-3 mb-3 bg-light d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong class="small"><i class="bi bi-chat-dots-fill text-primary me-1"></i>Private Mentor Messages</strong>
                        <span class="badge bg-info-subtle text-info-emphasis" id="eePinExpiry"></span>
                    </div>
                    <div id="eeMessagesList" class="d-flex flex-column gap-2" style="max-height:150px;overflow-y:auto;"></div>
                </div>

                <!-- Enter 4-Digit PIN & Logout -->
                <div id="eePinBox" class="border rounded-3 p-3 mb-3 d-none">
                    <label class="form-label small fw-bold">Enter 4-Digit Mentor Authorization PIN</label>
                    <div class="input-group">
                        <input type="text" id="eePinInput" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" class="form-control form-control-lg text-center font-mono fw-bold" placeholder="••••" style="letter-spacing:0.35em;">
                        <button type="button" class="btn btn-success fw-bold px-3" onclick="verifyEarlyExitPin()">Verify PIN &amp; Logout</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel (Stay Logged In)</button>
            </div>
        </div>
    </div>
</div>
<script>
window._earlyExitState = null;
window._earlyExitRemaining = 0;

function fmtMMSS(sec) {
    sec = Math.max(0, Math.floor(sec));
    const m = String(Math.floor(sec / 60)).padStart(2, '0');
    const s = String(sec % 60).padStart(2, '0');
    return `${m}:${s}`;
}

function updateEarlyExitTimersUI() {
    const rem = window._earlyExitRemaining;
    const isRestricted = window._earlyExitState && window._earlyExitState.is_restricted && rem > 0;
    const dashTimer = document.getElementById('dashRemainingTimer');
    const eeTimer = document.getElementById('eeRemainingTime');
    if (dashTimer) dashTimer.textContent = isRestricted ? fmtMMSS(rem) : '00:00';
    if (eeTimer) eeTimer.textContent = isRestricted ? fmtMMSS(rem) : '00:00';

    const badge = document.getElementById('dashExitBadge');
    const earlyActs = document.getElementById('dashEarlyExitActions');
    const normAct = document.getElementById('dashNormalLogoutAction');
    const card = document.getElementById('studentLoginTimerCard');
    if (!isRestricted && window._earlyExitState) {
        if (badge) { badge.className = 'badge bg-success ms-2'; badge.textContent = 'Logout Enabled'; }
        if (earlyActs) earlyActs.classList.add('d-none');
        if (normAct) normAct.classList.remove('d-none');
        if (card) card.style.borderLeftColor = '#10b981';
    }
}

async function refreshEarlyExitState() {
    try {
        const res = await fetch('/api/auth/early-exit.php?action=status').then(r => r.json());
        if (!res.success || !res.data) return;
        const d = res.data;
        window._earlyExitState = d;
        window._earlyExitRemaining = d.remaining_seconds || 0;

        if (document.getElementById('dashLoginTime')) document.getElementById('dashLoginTime').textContent = d.login_time_formatted || '--:--';
        if (document.getElementById('dashMinDuration')) document.getElementById('dashMinDuration').textContent = (d.minimum_minutes || 15) + ' MINUTES';
        if (document.getElementById('eeLoginTime')) document.getElementById('eeLoginTime').textContent = d.login_time_formatted || '--:--';
        if (document.getElementById('eeMinDuration')) document.getElementById('eeMinDuration').textContent = (d.minimum_minutes || 15) + ' minutes';
        if (document.getElementById('eeMinMinutesTxt')) document.getElementById('eeMinMinutesTxt').textContent = (d.minimum_minutes || 15) + ' minutes';
        if (document.getElementById('eeMentorName')) document.getElementById('eeMentorName').textContent = (d.mentor && d.mentor.mentor_name) ? d.mentor.mentor_name : 'Not Assigned (Contact HOD)';
        if (document.getElementById('eeRequestStatus')) document.getElementById('eeRequestStatus').textContent = d.latest_request ? d.latest_request.request_status : 'NOT_REQUESTED';

        const msgs = d.messages || [];
        const msgBox = document.getElementById('eeMessagesBox');
        const msgList = document.getElementById('eeMessagesList');
        if (msgs.length > 0 && msgBox && msgList) {
            msgBox.classList.remove('d-none');
            msgList.innerHTML = msgs.map(m => `
                <div class="p-2 rounded border bg-white small ${m.is_pin_delivery == 1 ? 'border-success bg-success-subtle' : ''}">
                    <div class="d-flex justify-content-between text-muted" style="font-size:0.72rem;"><strong>${m.sender_role}</strong><span>${m.created_at}</span></div>
                    <div class="mt-1" style="white-space:pre-line;">${m.message_text.replace(/</g,'&lt;')}</div>
                </div>
            `).join('');
        }
        if (d.active_pin_info && d.active_pin_info.pin_status === 'ACTIVE') {
            document.getElementById('eePinExpiry').textContent = 'Expires: ' + d.active_pin_info.expires_at;
        }
        updateEarlyExitTimersUI();
    } catch (e) {}
}

function showEarlyExitSection(id) {
    ['eeRequestBox', 'eePinBox'].forEach(b => {
        const el = document.getElementById(b);
        if (el) el.classList.toggle('d-none', b !== id);
    });
    if (id === 'eePinBox') document.getElementById('eePinInput')?.focus();
}

function openEarlyExitModal(mode = 'request') {
    refreshEarlyExitState().then(() => {
        if (mode === 'pin') showEarlyExitSection('eePinBox');
        else showEarlyExitSection('eeRequestBox');
        new bootstrap.Modal(document.getElementById('earlyExitModal')).show();
    });
}

async function submitEarlyExitRequest() {
    const msg = document.getElementById('eeRequestMessage')?.value || '';
    const res = await fetch('/api/auth/early-exit.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'request_pin', message: msg })
    }).then(r => r.json());
    const box = document.getElementById('eeAlertBox');
    if (res.success) {
        box.innerHTML = `<div class="alert alert-success py-2 px-3 small mb-0">${res.message}</div>`;
        refreshEarlyExitState();
    } else {
        box.innerHTML = `<div class="alert alert-danger py-2 px-3 small mb-0">${res.message || 'Could not send request.'}</div>`;
    }
}

async function verifyEarlyExitPin() {
    const pin = (document.getElementById('eePinInput')?.value || '').trim();
    const res = await fetch('/api/auth/early-exit.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'verify_pin_logout', pin: pin })
    }).then(r => r.json());
    const box = document.getElementById('eeAlertBox');
    if (res.success && res.data && res.data.authorized) {
        box.innerHTML = `<div class="alert alert-success py-2 px-3 small mb-0">PIN verified! Logging out...</div>`;
        setTimeout(() => { location.href = res.data.redirect_url || (window.APP_BASE_PATH + '/login.php?logged_out=1'); }, 600);
    } else {
        box.innerHTML = `<div class="alert alert-danger py-2 px-3 small mb-0">${res.message || 'Invalid PIN.'}</div>`;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    refreshEarlyExitState();
    setInterval(() => {
        if (window._earlyExitRemaining > 0) {
            window._earlyExitRemaining--;
            updateEarlyExitTimersUI();
        }
    }, 1000);
    setInterval(() => { if (!document.hidden) refreshEarlyExitState(); }, 15000);

    // Intercept Logout links before 15 minutes
    document.querySelectorAll('a[href*="/logout.php"]').forEach(a => {
        a.addEventListener('click', (e) => {
            if (window._earlyExitState && window._earlyExitState.is_restricted && window._earlyExitRemaining > 0) {
                e.preventDefault();
                openEarlyExitModal('request');
            }
        });
    });

    if (new URLSearchParams(location.search).get('early_exit_restricted') === '1') {
        openEarlyExitModal('request');
    }
});
</script>
<?php endif; ?>

<!-- EduSync Global App JS -->
<script src="<?= APP_BASE_PATH ?>/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var sheetBtn = document.getElementById('mobileSheetDrawerBtn');
    var moreModalEl = document.getElementById('mobileMoreModal');
    var sidebar = document.querySelector('.app-sidebar');
    var closeBtn = document.querySelector('.sidebar-close-btn');

    function closeSidebarDrawer() {
        if (sidebar) sidebar.classList.remove('show-sidebar');
        var bd = document.querySelector('.sidebar-backdrop');
        if (bd) bd.classList.remove('active');
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeSidebarDrawer);
    }

    if (sheetBtn && moreModalEl && sidebar) {
        sheetBtn.addEventListener('click', function() {
            var openAfterHide = function() {
                moreModalEl.removeEventListener('hidden.bs.modal', openAfterHide);
                var bd = document.querySelector('.sidebar-backdrop');
                if (!bd) {
                    bd = document.createElement('div');
                    bd.className = 'sidebar-backdrop';
                    document.body.appendChild(bd);
                }
                bd.onclick = closeSidebarDrawer;
                sidebar.classList.add('show-sidebar');
                bd.classList.add('active');
            };
            moreModalEl.addEventListener('hidden.bs.modal', openAfterHide);
        });
    }
});
</script>

</body>
</html>
