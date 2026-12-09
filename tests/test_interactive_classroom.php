<?php
/**
 * Automated Test Suite: Advanced Interactive Classroom System
 * Validates:
 * 1. Timetable-based live session initialization & 6-digit PIN / QR generation
 * 2. Section isolation & unauthorized student rejection
 * 3. Real-time slide synchronization & navigation controls
 * 4. Doubt submission, upvoting, faculty answering, and pinning
 * 5. Multi-format polls & quizzes, countdown timer, auto-scoring, and score confirmation
 * 6. Digital whiteboard vector stroke broadcasting and snapshot saving
 * 7. Student participation: Raise hand queue, emoji reactions, moderated chat
 * 8. Period attendance session linking without duplicate attendance records
 * 9. Session lifecycle: Pause, resume, and graceful termination
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/ClassroomService.php';
require_once __DIR__ . '/../services/AttendanceService.php';

$db = getDBConnection();

$totalTests = 0;
$passedTests = 0;

function assertTest(string $description, bool $condition, string $details = '') {
    global $totalTests, $passedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "========================================================\n";
echo " EduSync: Advanced Interactive Classroom Test Suite\n";
echo "========================================================\n\n";

// 1. Identify test faculty, student in Section 1, and student in Section 2
echo "--- Phase 0: Test Fixtures Verification ---\n";
$facUser = $db->query("SELECT u.id as user_id, f.id as faculty_id FROM users u JOIN faculty f ON u.id = f.user_id WHERE u.role_id = 2 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$stud1User = $db->query("SELECT u.id as user_id, s.id as student_id, s.section_id FROM users u JOIN students s ON u.id = s.user_id WHERE s.section_id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);

// Find or create student in different section (Section 2)
$stud2User = $db->query("SELECT u.id as user_id, s.id as student_id, s.section_id FROM users u JOIN students s ON u.id = s.user_id WHERE s.section_id != 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$stud2User) {
    // If no student in section 2, check if section 2 exists
    $sec2Id = (int)$db->query("SELECT id FROM sections WHERE id != 1 LIMIT 1")->fetchColumn();
    if (!$sec2Id) {
        $db->exec("INSERT INTO sections (name, class_id, department_id, semester) VALUES ('B', 1, 1, 1)");
        $sec2Id = (int)$db->lastInsertId();
    }
    // Create test user and student in section 2
    $existingU = $db->query("SELECT id FROM users WHERE username = 'stud_b'")->fetch(PDO::FETCH_ASSOC);
    if ($existingU) {
        $u2Id = (int)$existingU['id'];
    } else {
        $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES ('stud_b', 'stud_b@edusync.local', 'dummy', 3, 'Student', 'active')")->execute();
        $u2Id = (int)$db->lastInsertId();
    }
    $db->prepare("INSERT INTO students (user_id, register_number, name, email, department_id, section_id, academic_year_id, semester_id) VALUES (?, 'REG-SEC-B', 'Section B Student', 'stud_b@edusync.local', 1, ?, 1, 1) ON DUPLICATE KEY UPDATE section_id = VALUES(section_id)")->execute([$u2Id, $sec2Id]);
    $s2Id = (int)$db->query("SELECT id FROM students WHERE user_id = {$u2Id}")->fetchColumn();
    $stud2User = ['user_id' => $u2Id, 'student_id' => $s2Id, 'section_id' => $sec2Id];
}

// Find a valid timetable schedule for test faculty
$tt = $db->query("SELECT * FROM timetables WHERE faculty_id = {$facUser['faculty_id']} AND section_id = 1 AND status = 'scheduled' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$tt) {
    // Find any timetable or insert a test period
    $subId = (int)$db->query("SELECT id FROM subjects LIMIT 1")->fetchColumn();
    $clsId = (int)$db->query("SELECT id FROM classrooms LIMIT 1")->fetchColumn();
    $db->prepare("INSERT INTO timetables (academic_year_id, department_id, class_id, section_id, semester, subject_id, faculty_id, classroom_id, weekday, period_number, start_time, end_time, status) VALUES (1, 1, 1, 1, 1, ?, ?, ?, 'Monday', 1, '09:00:00', '09:50:00', 'scheduled')")
       ->execute([$subId, $facUser['faculty_id'], $clsId]);
    $ttId = (int)$db->lastInsertId();
    $tt = $db->query("SELECT * FROM timetables WHERE id = {$ttId}")->fetch(PDO::FETCH_ASSOC);
}

assertTest("Faculty test fixture exists", !empty($facUser['faculty_id']));
assertTest("Student in Section 1 exists", !empty($stud1User['student_id']));
assertTest("Student in Section 2 exists (for access control test)", !empty($stud2User['student_id']) && $stud2User['section_id'] != 1);
assertTest("Timetable period entry verified", !empty($tt['id']));

echo "\n--- Phase 1: Live Classroom Session Launch ---\n";
$sessionData = ClassroomService::startSession(
    (int)$facUser['faculty_id'],
    (int)$tt['id']
);

$sessionId = $sessionData['session_id'];
$sessionCode = $sessionData['session_code'];

assertTest("Session created with valid ID", $sessionId > 0);
assertTest("6-digit numeric joining PIN generated", strlen($sessionCode) === 6 && ctype_digit($sessionCode));
assertTest("QR Code payload generated", strpos($sessionData['qr_payload'], 'EDUSYNC:CLASSROOM:') === 0);
assertTest("Initial slide starts at 1", $sessionData['current_slide'] === 1);
assertTest("Session status is active", $sessionData['status'] === 'active');

// Verify database record & compatibility view
$dbSess = $db->query("SELECT * FROM classroom_sessions WHERE id = {$sessionId}")->fetch(PDO::FETCH_ASSOC);
assertTest("Compatibility view classroom_sessions reflects session", !empty($dbSess));
assertTest("Subject & Section linked correctly from timetable", (int)$dbSess['subject_id'] === (int)$tt['subject_id'] && (int)$dbSess['section_id'] === 1);

echo "\n--- Phase 2: Access Control & Section Isolation ---\n";
// Authorized student joins
$studState = ClassroomService::joinSession($sessionCode, (int)$stud1User['user_id']);
assertTest("Authorized Section 1 student joins successfully", !empty($studState) && $studState['session_id'] === $sessionId);

// Unauthorized student from section 2 attempts to join
$rejected = false;
try {
    ClassroomService::joinSession($sessionCode, (int)$stud2User['user_id']);
} catch (Exception $e) {
    $rejected = true;
}
assertTest("Unauthorized Section 2 student is strictly rejected", $rejected);

// Check participants list
$participants = ClassroomService::getParticipantsList($sessionId);
assertTest("Participants list includes joined student", count($participants) >= 1);
assertTest("Participant connection state is online/connected", $participants[0]['connection_status'] === 'online');

echo "\n--- Phase 3: Slide Synchronization & Controls ---\n";
// Faculty changes slide to next
$nextState = ClassroomService::changeSlide($sessionId, (int)$facUser['user_id'], 'next');
assertTest("Slide navigated to next (Slide 2)", $nextState['current_slide'] === 2);

// Slide jump to slide 4
$gotoState = ClassroomService::changeSlide($sessionId, (int)$facUser['user_id'], 'goto', 4);
assertTest("Slide jumped directly to Slide 4", $gotoState['current_slide'] === 4);

// Slide thumbnails fetch
$slides = ClassroomService::getSlides($sessionId);
assertTest("getSlides returns presentation slides cards", count($slides) >= 4);

echo "\n--- Phase 4: Doubts & Questions Clearance ---\n";
// Student submits doubt
$doubt = ClassroomService::submitQuestion($sessionId, (int)$stud1User['user_id'], "What is the time complexity of QuickSelect?");
assertTest("Student submitted doubt successfully", !empty($doubt['id']) && $doubt['status'] === 'pending');

// Student submits anonymous doubt
$anonDoubt = ClassroomService::submitQuestion($sessionId, (int)$stud1User['user_id'], "Can we review the recurrence relation?", true);
assertTest("Student submitted anonymous doubt", !empty($anonDoubt['id']) && $anonDoubt['is_anonymous'] === true);

// Student upvotes doubt
$upvotes = ClassroomService::upvoteQuestion((int)$doubt['id'], (int)$stud1User['user_id']);
assertTest("Upvoting increments doubt upvote count", $upvotes === 1);

// Faculty pins doubt
$pinOk = ClassroomService::pinQuestion((int)$doubt['id'], (int)$facUser['user_id'], true);
assertTest("Faculty pinned doubt to the top", $pinOk);

// Faculty answers doubt
$ansOk = ClassroomService::answerQuestion((int)$doubt['id'], (int)$facUser['user_id'], "QuickSelect runs in O(n) average time complexity and O(n^2) worst case.");
assertTest("Faculty answered doubt", $ansOk);

$qList = ClassroomService::getQuestions($sessionId, (int)$stud1User['user_id']);
$ansQ = array_values(array_filter($qList, fn($q) => $q['id'] === (int)$doubt['id']))[0] ?? null;
assertTest("Doubt record reflects answered state with answer text", !empty($ansQ) && $ansQ['is_answered'] === true && !empty($ansQ['answer_text']));

echo "\n--- Phase 5: Interactive Polls & Quizzes ---\n";
// Faculty creates quiz question
$poll = ClassroomService::createPoll(
    $sessionId,
    (int)$facUser['user_id'],
    "Which sorting algorithm is stable and has O(n log n) worst-case time?",
    ["Quick Sort", "Merge Sort", "Heap Sort", "Selection Sort"],
    "quiz",
    60,
    false,
    1, // Option 2 (Merge Sort) is correct (0-indexed: 1)
    2  // 2 points
);
assertTest("Live quiz poll created with 4 options", !empty($poll['id']) && count($poll['options']) === 4);

// Student votes for Merge Sort
$correctOptId = $poll['options'][1]['id'];
$voteRes = ClassroomService::votePoll((int)$poll['id'], (int)$stud1User['user_id'], $correctOptId);
assertTest("Student recorded vote on poll", $voteRes['total_votes'] === 1);

// Prevent duplicate voting
$dupVoteFailed = false;
try {
    ClassroomService::votePoll((int)$poll['id'], (int)$stud1User['user_id'], $poll['options'][0]['id']);
} catch (Exception $e) {
    $dupVoteFailed = true;
}
assertTest("Duplicate voting by same student is rejected", $dupVoteFailed);

// Faculty closes poll
$closed = ClassroomService::closePoll((int)$poll['id'], (int)$facUser['user_id']);
assertTest("Poll closed and response breakdown compiled", $closed['total_votes'] === 1 && $closed['correct_option_id'] === $correctOptId);

// Faculty confirms quiz scores
$awarded = ClassroomService::confirmQuizScores((int)$poll['id'], (int)$facUser['user_id']);
assertTest("Faculty confirmed quiz scores for winners", $awarded === 1);

echo "\n--- Phase 6: Digital Whiteboard & Annotations ---\n";
// Broadcast vector stroke
$strokeOk = ClassroomService::broadcastStroke($sessionId, (int)$facUser['user_id'], [
    'prevX' => 0.1, 'prevY' => 0.2, 'currX' => 0.3, 'currY' => 0.4, 'color' => '#4f46e5', 'size' => 4, 'tool' => 'pen'
]);
assertTest("Vector stroke broadcasted successfully", $strokeOk);

// Toggle collaborative student drawing permission
$permOk = ClassroomService::toggleStudentDrawing($sessionId, (int)$facUser['user_id'], true);
assertTest("Collaborative student drawing toggled on", $permOk);

// Save whiteboard snapshot (minimal 1x1 transparent PNG base64)
$dummyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$snapUrl = ClassroomService::saveWhiteboardSnapshot($sessionId, (int)$facUser['user_id'], $dummyPng, 4);
assertTest("Whiteboard snapshot saved to disk and database", !empty($snapUrl) && strpos($snapUrl, 'uploads/whiteboard/') !== false);

$snapshots = ClassroomService::getWhiteboardSnapshots($sessionId);
assertTest("getWhiteboardSnapshots returns saved snapshot", count($snapshots) >= 1);

echo "\n--- Phase 7: Student Participation (Hand Raise, Reactions, Chat) ---\n";
// Student raises hand
$handOk = ClassroomService::toggleRaiseHand($sessionId, (int)$stud1User['user_id'], true);
assertTest("Student raised hand", $handOk);

$pListWithHand = ClassroomService::getParticipantsList($sessionId);
$hStudent = array_values(array_filter($pListWithHand, fn($p) => $p['student_id'] === (int)$stud1User['student_id']))[0] ?? null;
assertTest("Participant list shows hand_raised = true", !empty($hStudent) && $hStudent['hand_raised'] === true);

// Faculty lowers all hands
$lowerOk = ClassroomService::lowerAllHands($sessionId, (int)$facUser['user_id']);
assertTest("Faculty lowered all hands", $lowerOk);

// Send emoji reaction
$reactOk = ClassroomService::sendReaction($sessionId, (int)$stud1User['user_id'], '👏');
assertTest("Emoji reaction sent successfully", $reactOk);

// Send chat message
$chatMsg = ClassroomService::sendChatMessage($sessionId, (int)$stud1User['user_id'], "Test Student", "Student", "Thank you professor for the explanation!");
assertTest("Student sent chat message", !empty($chatMsg['id']));

// Faculty moderates chat message
$modOk = ClassroomService::moderateChatMessage($sessionId, (int)$facUser['user_id'], (int)$chatMsg['id']);
assertTest("Faculty moderated / hid chat message", $modOk);

echo "\n--- Phase 8: Period Attendance Session Linking ---\n";
// Faculty opens period attendance session linked to this classroom
$attRes = ClassroomService::openPeriodAttendanceSession($sessionId, (int)$facUser['user_id'], 'QR', 50);
assertTest("Period attendance session linked to live classroom", !empty($attRes['attendance_session_id']));

$dbSessAfterAtt = $db->query("SELECT attendance_session_id FROM presentation_sessions WHERE id = {$sessionId}")->fetch(PDO::FETCH_ASSOC);
assertTest("presentation_sessions.attendance_session_id matches", (int)$dbSessAfterAtt['attendance_session_id'] === (int)$attRes['attendance_session_id']);

// Verify attendance session has timetable_id associated
$attSessRow = $db->query("SELECT * FROM attendance_sessions WHERE id = {$attRes['attendance_session_id']}")->fetch(PDO::FETCH_ASSOC);
assertTest("Attendance session linked to correct timetable period", (int)$attSessRow['timetable_id'] === (int)$tt['id']);

// Verify student is NOT automatically marked present just for joining classroom
$recsCount = (int)$db->query("SELECT COUNT(*) FROM attendance_records WHERE session_id = {$attRes['attendance_session_id']} AND student_id = {$stud1User['student_id']}")->fetchColumn();
assertTest("Attendance record not created automatically on classroom join", $recsCount === 0);

echo "\n--- Phase 9: Session Lifecycle & Termination ---\n";
// Toggle pause
$pauseState = ClassroomService::togglePause($sessionId, (int)$facUser['faculty_id']);
assertTest("Session paused successfully", $pauseState['status'] === 'paused');

// Toggle resume
$resumeState = ClassroomService::togglePause($sessionId, (int)$facUser['faculty_id']);
assertTest("Session resumed to active", $resumeState['status'] === 'active');

// End session
$endOk = ClassroomService::endSession($sessionId, (int)$facUser['faculty_id']);
assertTest("Faculty ended classroom session", $endOk);

$endedState = ClassroomService::getSessionState($sessionId);
assertTest("Session state reflects ended status", $endedState['status'] === 'ended');

// Participants connection status updated to disconnected / left
$partAfterEnd = $db->query("SELECT status, connection_status FROM presentation_participants WHERE session_id = {$sessionId} AND student_id = {$stud1User['student_id']}")->fetch(PDO::FETCH_ASSOC);
assertTest("Participant marked disconnected / left after session ends", $partAfterEnd['status'] === 'left' && $partAfterEnd['connection_status'] === 'disconnected');

// Attempting to join ended session
$joinEndedFailed = false;
try {
    ClassroomService::joinSession($sessionCode, (int)$stud1User['user_id']);
} catch (Exception $e) {
    $joinEndedFailed = true;
}
assertTest("Attempting to join ended session is rejected", $joinEndedFailed);

echo "\n========================================================\n";
echo " Interactive Classroom Test Suite Finished\n";
echo " Total: {$totalTests} | Passed: {$passedTests} | Failed: " . ($totalTests - $passedTests) . "\n";
echo "========================================================\n";

if ($totalTests === $passedTests) {
    echo "\n>>> ALL 9 ACCEPTANCE CRITERIA VALIDATED WITH 100% PASS RATE <<<\n";
    exit(0);
} else {
    echo "\n>>> SOME TESTS FAILED <<<\n";
    exit(1);
}
