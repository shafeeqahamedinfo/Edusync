<?php
/**
 * EduSync Role-Based Collapsible Sidebar Navigation
 */
$currentUser = getCurrentUser();
$role = $currentUser['role_name'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

function isActiveLink(string $dir, string $page, string $currentDir, string $currentPage): string {
    if ($dir === '' || $dir === 'edu') {
        return ($currentPage === $page) ? 'active' : '';
    }
    return ($currentDir === $dir && $currentPage === $page) ? 'active' : '';
}
?>
<aside class="app-sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="bi bi-mortarboard-fill"></i>
        </div>
        <div class="brand-text" style="min-width:0; flex:1;">
            <h4>EduSync</h4>
            <span><?= htmlspecialchars($role) ?> Portal</span>
        </div>
        <button type="button" class="btn btn-sm text-white d-lg-none sidebar-close-btn flex-shrink-0" aria-label="Close Navigation Menu" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,0.12);border-radius:8px;border:none;">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <?php if ($role === 'Admin'): ?>
            <div class="nav-section-title">Overview</div>
            <a href="<?= APP_BASE_PATH ?>/admin/dashboard.php" class="nav-link <?= isActiveLink('admin', 'dashboard.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>

            <div class="nav-section-title">Academic Hierarchy</div>
            <a href="<?= APP_BASE_PATH ?>/admin/departments.php" class="nav-link <?= isActiveLink('admin', 'departments.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-diagram-3-fill"></i><span>Departments</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/sections.php" class="nav-link <?= isActiveLink('admin', 'sections.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-collection-fill"></i><span>Sections</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/subjects.php" class="nav-link <?= isActiveLink('admin', 'subjects.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-journal-bookmark-fill"></i><span>Subjects</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/classrooms.php" class="nav-link <?= isActiveLink('admin', 'classrooms.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-geo-alt-fill"></i><span>Classrooms (GPS)</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/bookings.php" class="nav-link <?= isActiveLink('admin', 'bookings.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-building-gear"></i><span>Classroom Bookings</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/timetable.php" class="nav-link <?= isActiveLink('admin', 'timetable.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-calendar-week-fill"></i><span>Timetables</span>
            </a>

            <div class="nav-section-title">Stakeholders</div>
            <a href="<?= APP_BASE_PATH ?>/admin/faculty.php" class="nav-link <?= isActiveLink('admin', 'faculty.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-person-video3"></i><span>Faculty</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/students.php" class="nav-link <?= isActiveLink('admin', 'students.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-people-fill"></i><span>Students</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/mentors.php" class="nav-link <?= isActiveLink('admin', 'mentors.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-person-heart"></i><span>Mentor Management</span>
            </a>

            <div class="nav-section-title">Attendance & Classroom</div>
            <a href="<?= APP_BASE_PATH ?>/admin/attendance.php" class="nav-link <?= isActiveLink('admin', 'attendance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-qr-code-scan"></i><span>Attendance Hub</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/presentations.php" class="nav-link <?= isActiveLink('admin', 'presentations.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-easel2-fill"></i><span>Live Presentations</span>
            </a>

            <div class="nav-section-title">Learning & Evaluation</div>
            <a href="<?= APP_BASE_PATH ?>/admin/assignments.php" class="nav-link <?= isActiveLink('admin', 'assignments.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-file-earmark-check-fill"></i><span>Assignments</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/materials.php" class="nav-link <?= isActiveLink('admin', 'materials.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-folder-fill"></i><span>Study Materials</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/marks.php" class="nav-link <?= isActiveLink('admin', 'marks.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-award-fill"></i><span>Internal Marks</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/academic-reports.php" class="nav-link <?= isActiveLink('admin', 'academic-reports.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-file-earmark-bar-graph-fill"></i><span>Academic Reports</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/reports.php" class="nav-link <?= isActiveLink('admin', 'reports.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-clock-history"></i><span>Attendance Registers</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/admin/settings.php" class="nav-link <?= isActiveLink('admin', 'settings.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-gear-fill"></i><span>System Settings</span>
            </a>

        <?php elseif ($role === 'Faculty'): ?>
            <div class="nav-section-title">Dashboard & Schedule</div>
            <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="nav-link <?= isActiveLink('faculty', 'dashboard.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/timetable.php" class="nav-link <?= isActiveLink('faculty', 'timetable.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-calendar-week-fill"></i><span>Timetable</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="nav-link <?= isActiveLink('faculty', 'mentor.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-person-heart"></i><span>Mentor &amp; Mentee</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/bookings.php" class="nav-link <?= isActiveLink('faculty', 'bookings.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-building-check"></i><span>Classroom Booking</span>
            </a>
            <?php
            require_once __DIR__ . '/../services/ClassroomBookingAuthorityService.php';
            if (ClassroomBookingAuthorityService::isDesignatedApprover((int)($currentUser['faculty_id'] ?? 0))):
            ?>
            <a href="<?= APP_BASE_PATH ?>/faculty/booking-approvals.php" class="nav-link <?= isActiveLink('faculty', 'booking-approvals.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-shield-check"></i><span>Booking Approvals</span>
            </a>
            <?php endif; ?>

            <div class="nav-section-title">Attendance & Security</div>
            <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" class="nav-link <?= isActiveLink('faculty', 'attendance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-calendar2-check-fill"></i><span>My Period Attendance</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/start-attendance.php" class="nav-link <?= isActiveLink('faculty', 'start-attendance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-qr-code"></i><span>Live QR/PIN Console</span>
            </a>

            <div class="nav-section-title">Interactive Classroom</div>
            <a href="<?= APP_BASE_PATH ?>/faculty/presentation.php" class="nav-link <?= isActiveLink('faculty', 'presentation.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-file-slides-fill"></i><span>Presentations (Upload)</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php" class="nav-link <?= isActiveLink('faculty', 'start-classroom.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-broadcast-pin"></i><span>Live Classroom Console</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/questions.php" class="nav-link <?= isActiveLink('faculty', 'questions.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-question-circle-fill"></i><span>Live Questions</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/polls.php" class="nav-link <?= isActiveLink('faculty', 'polls.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-pie-chart-fill"></i><span>Live Polls</span>
            </a>

            <div class="nav-section-title">Academic Modules</div>
            <a href="<?= APP_BASE_PATH ?>/faculty/assignments.php" class="nav-link <?= isActiveLink('faculty', 'assignments.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-file-earmark-text-fill"></i><span>Assignments</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/materials.php" class="nav-link <?= isActiveLink('faculty', 'materials.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-cloud-arrow-up-fill"></i><span>Study Materials</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/marks.php" class="nav-link <?= isActiveLink('faculty', 'marks.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-pencil-square"></i><span>Enter Marks</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/academic-reports.php" class="nav-link <?= isActiveLink('faculty', 'academic-reports.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-file-earmark-bar-graph-fill"></i><span>Course Academic Reports</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/reports.php" class="nav-link <?= isActiveLink('faculty', 'reports.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-clock-history"></i><span>Attendance Registers</span>
            </a>

        <?php elseif ($role === 'Student'): ?>
            <div class="nav-section-title">Student Hub</div>
            <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="nav-link <?= isActiveLink('student', 'dashboard.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/profile.php" class="nav-link <?= isActiveLink('student', 'profile.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-person-badge-fill"></i><span>My Profile</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/mentor.php" class="nav-link <?= isActiveLink('student', 'mentor.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-person-heart"></i><span>Mentor &amp; Mentee</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/timetable.php" class="nav-link <?= isActiveLink('student', 'timetable.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-calendar3"></i><span>Timetable</span>
            </a>

            <div class="nav-section-title">Smart Attendance</div>
            <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="nav-link <?= isActiveLink('student', 'scan-attendance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-qr-code-scan"></i><span>Scan Attendance (GPS)</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/attendance.php" class="nav-link <?= isActiveLink('student', 'attendance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-check2-circle"></i><span>My Attendance</span>
            </a>

            <div class="nav-section-title">Interactive Classroom</div>
            <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="nav-link <?= isActiveLink('student', 'join-classroom.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-box-arrow-in-right"></i><span>Join Classroom Code</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/classroom.php" class="nav-link <?= isActiveLink('student', 'classroom.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-easel-fill"></i><span>Live Presentation</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/feedback.php" class="nav-link <?= isActiveLink('student', 'feedback.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-star-fill"></i><span>Classroom Feedback</span>
            </a>

            <div class="nav-section-title">Academics</div>
            <a href="<?= APP_BASE_PATH ?>/student/assignments.php" class="nav-link <?= isActiveLink('student', 'assignments.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-journal-check"></i><span>Assignments</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/materials.php" class="nav-link <?= isActiveLink('student', 'materials.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-journal-arrow-down"></i><span>Study Materials</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/marks.php" class="nav-link <?= isActiveLink('student', 'marks.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-award-fill"></i><span>My Internal Marks</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/performance.php" class="nav-link <?= isActiveLink('student', 'performance.php', $currentDir, $currentPage) ?>">
                <i class="bi bi-speedometer2"></i><span>Academic Analytics</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="user-mini">
            <div class="avatar-circle">
                <?= strtoupper(substr($currentUser['username'] ?? 'U', 0, 1)) ?>
            </div>
            <div class="user-mini-info">
                <div class="user-mini-name"><?= htmlspecialchars($currentUser['profile']['name'] ?? $currentUser['username'] ?? 'User') ?></div>
                <div class="user-mini-role"><?= htmlspecialchars($role) ?></div>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/logout.php" class="text-danger" title="Logout" style="font-size:1.15rem;">
            <i class="bi bi-box-arrow-right"></i>
        </a>
    </div>
</aside>
