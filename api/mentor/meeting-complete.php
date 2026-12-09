<?php
/**
 * EduSync – Meeting Completion & Photo Evidence API
 * Enforces mentor ownership, CSRF, real image MIME/extension checks, 5MB limit, and audit logging.
 */
require_once __DIR__ . '/../../middleware/role.php';

const MENTOR_PHOTO_MAX_BYTES = 5 * 1024 * 1024; // 5 MB per image
const MENTOR_PHOTO_MAX_COUNT = 10;
const MENTOR_PHOTO_DIR = __DIR__ . '/../../storage/mentor_photos';

$user = requireAnyRole(['Faculty', 'Admin']);
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function validateCsrfOrFail(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        jsonResponse(false, 'Invalid or missing CSRF security token.', [], 403);
    }
}

function fetchAuthorizedMeeting(PDO $db, int $meetingId, array $user, bool $requireOwner = false): array {
    $stmt = $db->prepare("
        SELECT mm.*,
               f.name AS mentor_name, f.employee_id AS mentor_staff_id,
               s.name AS student_name, s.register_number,
               d.name AS department_name,
               COALESCE(c.name, d.name) AS program_name,
               ay.year_name,
               COALESCE(sem.semester_name, sem.name, CONCAT('Semester ', sem.semester_number)) AS semester_name,
               sec.name AS section_name
        FROM mentor_meetings mm
        JOIN faculty f ON mm.mentor_id = f.id
        JOIN students s ON mm.student_id = s.id
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN sections sec ON s.section_id = sec.id
        LEFT JOIN classes c ON sec.class_id = c.id
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
        LEFT JOIN semesters sem ON s.semester_id = sem.id
        WHERE mm.id = ?
    ");
    $stmt->execute([$meetingId]);
    $meeting = $stmt->fetch();
    if (!$meeting) {
        jsonResponse(false, 'Meeting record not found.', [], 404);
    }

    $isAdmin = strcasecmp($user['role_name'], 'Admin') === 0;
    $facultyId = (int)($user['faculty_id'] ?? 0);

    if ($requireOwner) {
        if ($isAdmin || (int)$meeting['mentor_id'] !== $facultyId) {
            jsonResponse(false, 'Forbidden: Only the assigned mentor can modify or complete this meeting.', [], 403);
        }
    } else {
        if (!$isAdmin && (int)$meeting['mentor_id'] !== $facultyId) {
            jsonResponse(false, 'Forbidden: You are not authorized to view this meeting.', [], 403);
        }
    }
    return $meeting;
}

function processUploadedPhotos(PDO $db, array $meeting, int $userId, int $existingCount): array {
    if (empty($_FILES['photos']) || !isset($_FILES['photos']['name']) || !is_array($_FILES['photos']['name'])) {
        return [];
    }

    if (!is_dir(MENTOR_PHOTO_DIR)) {
        mkdir(MENTOR_PHOTO_DIR, 0750, true);
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];

    $names = $_FILES['photos']['name'];
    $tmps  = $_FILES['photos']['tmp_name'];
    $errs  = $_FILES['photos']['error'];
    $sizes = $_FILES['photos']['size'];

    $selectedCount = 0;
    foreach ($names as $i => $n) {
        if ($errs[$i] !== UPLOAD_ERR_NO_FILE) $selectedCount++;
    }
    if ($existingCount + $selectedCount > MENTOR_PHOTO_MAX_COUNT) {
        throw new InvalidArgumentException('Maximum ' . MENTOR_PHOTO_MAX_COUNT . ' photographs allowed per meeting.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $saved = [];

    foreach ($names as $i => $origName) {
        $err = $errs[$i];
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK) {
            throw new RuntimeException("Upload failed for {$origName} (error code {$err}).");
        }
        $size = (int)$sizes[$i];
        if ($size <= 0 || $size > MENTOR_PHOTO_MAX_BYTES) {
            throw new InvalidArgumentException("{$origName} exceeds the 5 MB per-image limit.");
        }

        $ext = strtolower(pathinfo((string)$origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            throw new InvalidArgumentException("Unsupported extension for {$origName}. Allowed: JPG, JPEG, PNG, WEBP.");
        }

        $tmpPath = $tmps[$i];
        if (!is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid upload source.');
        }

        $realMime = $finfo->file($tmpPath);
        if (!isset($allowedMime[$realMime])) {
            throw new InvalidArgumentException("Invalid image MIME type ({$realMime}) for {$origName}.");
        }

        $safeExt = $allowedMime[$realMime];
        $newFilename = sprintf('m_%d_%s.%s', (int)$meeting['id'], bin2hex(random_bytes(8)), $safeExt);
        $destPath = MENTOR_PHOTO_DIR . DIRECTORY_SEPARATOR . $newFilename;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            throw new RuntimeException("Failed to store {$origName} securely on server.");
        }

        $locationLabel = trim((string)($_POST['meeting_location'] ?? $meeting['meeting_location'] ?? ''));
        if ($locationLabel === '') {
            $locationLabel = ($meeting['meeting_type'] ?? 'In-person') === 'Online' ? 'Online Meeting' : 'Campus / In-person';
        }
        $lat = isset($_POST['latitude']) && is_numeric($_POST['latitude']) ? (float)$_POST['latitude'] : null;
        $lng = isset($_POST['longitude']) && is_numeric($_POST['longitude']) ? (float)$_POST['longitude'] : null;

        $ins = $db->prepare("
            INSERT INTO mentor_meeting_photos (meeting_id, mentor_id, student_id, image_path, original_filename, mime_type, file_size, location_label, latitude, longitude)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            (int)$meeting['id'],
            (int)$meeting['mentor_id'],
            (int)$meeting['student_id'],
            $newFilename,
            mb_substr(basename((string)$origName), 0, 250),
            $realMime,
            $size,
            mb_substr($locationLabel, 0, 180),
            $lat,
            $lng
        ]);
        $photoId = (int)$db->lastInsertId();
        $saved[] = $photoId;

        logAudit($userId, 'MENTOR_PHOTO_UPLOADED', 'mentor_meeting_photos', $photoId, "Meeting #{$meeting['id']}: {$newFilename}");
    }

    return $saved;
}

try {
    if ($method === 'GET') {
        $meetingId = (int)($_GET['meeting_id'] ?? 0);
        if ($meetingId <= 0) jsonResponse(false, 'Meeting ID is required.', [], 400);

        $meeting = fetchAuthorizedMeeting($db, $meetingId, $user, false);
        $pStmt = $db->prepare("SELECT id, original_filename, mime_type, file_size, location_label, latitude, longitude, uploaded_at FROM mentor_meeting_photos WHERE meeting_id = ? ORDER BY uploaded_at ASC, id ASC");
        $pStmt->execute([$meetingId]);
        $photos = $pStmt->fetchAll();

        jsonResponse(true, 'Meeting details loaded.', [
            'meeting'        => $meeting,
            'photos'         => $photos,
            'max_bytes'      => MENTOR_PHOTO_MAX_BYTES,
            'max_count'      => MENTOR_PHOTO_MAX_COUNT,
            'csrf_token'     => $_SESSION['csrf_token'],
        ]);
    }

    if ($method === 'POST') {
        validateCsrfOrFail();
        $action = $_POST['action'] ?? '';
        $meetingId = (int)($_POST['meeting_id'] ?? 0);
        if ($meetingId <= 0) jsonResponse(false, 'Meeting ID is required.', [], 400);

        $meeting = fetchAuthorizedMeeting($db, $meetingId, $user, true);

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM mentor_meeting_photos WHERE meeting_id = ?");
        $cntStmt->execute([$meetingId]);
        $existingPhotoCount = (int)$cntStmt->fetchColumn();

        if ($action === 'upload_photos') {
            if ($meeting['completion_status'] === 'COMPLETED' || empty($meeting['is_editable'])) {
                jsonResponse(false, 'This meeting is already completed and closed.', [], 403);
            }
            $db->beginTransaction();
            try {
                $saved = processUploadedPhotos($db, $meeting, (int)$user['id'], $existingPhotoCount);
                if (empty($saved)) {
                    throw new InvalidArgumentException('Please select at least one valid photograph to upload.');
                }
                // Business Rule 8: Never automatically mark completed merely because an image was uploaded.
                $db->commit();
                jsonResponse(true, count($saved) . ' photograph(s) uploaded.', ['uploaded_ids' => $saved]);
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
        }

        if ($action === 'delete_photo') {
            if ($meeting['completion_status'] === 'COMPLETED' || empty($meeting['is_editable'])) {
                jsonResponse(false, 'This meeting is already completed and closed.', [], 403);
            }
            $photoId = (int)($_POST['photo_id'] ?? 0);
            $pStmt = $db->prepare("SELECT * FROM mentor_meeting_photos WHERE id = ? AND meeting_id = ?");
            $pStmt->execute([$photoId, $meetingId]);
            $photo = $pStmt->fetch();
            if (!$photo) jsonResponse(false, 'Photograph not found.', [], 404);

            if ($meeting['completion_status'] === 'COMPLETED' && $meeting['meeting_type'] === 'In-person' && $existingPhotoCount <= 1) {
                jsonResponse(false, 'An in-person completed meeting must retain at least one photograph.', [], 400);
            }

            $db->prepare("DELETE FROM mentor_meeting_photos WHERE id = ?")->execute([$photoId]);
            $filePath = MENTOR_PHOTO_DIR . DIRECTORY_SEPARATOR . basename($photo['image_path']);
            if (is_file($filePath)) @unlink($filePath);

            logAudit((int)$user['id'], 'MENTOR_PHOTO_DELETED', 'mentor_meeting_photos', $photoId, "Meeting #{$meetingId}: {$photo['original_filename']}");
            jsonResponse(true, 'Photograph removed.');
        }

        if ($action === 'complete_meeting') {
            if ($meeting['completion_status'] === 'COMPLETED' || empty($meeting['is_editable'])) {
                jsonResponse(false, 'This meeting is already completed and closed.', [], 403);
            }
            $topic = trim((string)($_POST['meeting_title'] ?? ''));
            $actualDate = trim((string)($_POST['actual_meeting_date'] ?? ''));
            $location = trim((string)($_POST['meeting_location'] ?? ''));
            $summary = trim((string)($_POST['meeting_summary'] ?? ''));
            $concerns = trim((string)($_POST['student_concerns'] ?? ''));
            $guidance = trim((string)($_POST['guidance_provided'] ?? ''));
            $actions = trim((string)($_POST['action_items'] ?? ''));
            $followReq = ((string)($_POST['follow_up_required'] ?? '0')) === '1' ? 1 : 0;
            $followDate = $followReq && !empty($_POST['follow_up_date']) ? trim((string)$_POST['follow_up_date']) : null;
            $remarks = trim((string)($_POST['mentor_remarks'] ?? ''));
            $sharePhotos = !empty($_POST['share_photos_with_student']) ? 1 : 0;

            if ($topic === '' || $actualDate === '' || $summary === '') {
                jsonResponse(false, 'Meeting topic, actual meeting date, and discussion summary are required.', [], 400);
            }
            if ($followReq && empty($followDate)) {
                jsonResponse(false, 'Please provide a follow-up date when follow-up is required.', [], 400);
            }

            $db->beginTransaction();
            try {
                $newlySaved = processUploadedPhotos($db, $meeting, (int)$user['id'], $existingPhotoCount);
                $totalPhotos = $existingPhotoCount + count($newlySaved);

                if ($meeting['meeting_type'] === 'In-person' && $totalPhotos < 1) {
                    throw new InvalidArgumentException('At least one meeting photograph is required to complete an In-person meeting.');
                }

                $wasCompleted = ($meeting['completion_status'] === 'COMPLETED');
                $upd = $db->prepare("
                    UPDATE mentor_meetings
                    SET meeting_title = ?,
                        actual_meeting_date = ?,
                        meeting_location = ?,
                        meeting_summary = ?,
                        student_concerns = ?,
                        guidance_provided = ?,
                        action_items = ?,
                        follow_up_required = ?,
                        follow_up_date = ?,
                        mentor_remarks = ?,
                        share_photos_with_student = ?,
                        meeting_status = 'Completed',
                        completion_status = 'COMPLETED',
                        is_editable = 0,
                        completed_at = COALESCE(completed_at, NOW())
                    WHERE id = ? AND mentor_id = ?
                ");
                $upd->execute([
                    $topic, $actualDate, $location ?: null, $summary, $concerns ?: null,
                    $guidance ?: null, $actions ?: null, $followReq, $followDate,
                    $remarks ?: null, $sharePhotos, $meetingId, (int)$meeting['mentor_id']
                ]);

                if (!empty($meeting['request_id'])) {
                    $db->prepare("UPDATE mentor_meeting_requests SET request_status = 'Completed' WHERE id = ?")
                       ->execute([(int)$meeting['request_id']]);
                }

                logAudit(
                    (int)$user['id'],
                    $wasCompleted ? 'MENTOR_MEETING_REPORT_UPDATED' : 'MENTOR_MEETING_COMPLETED',
                    'mentor_meetings',
                    $meetingId,
                    "Photos: {$totalPhotos}, Type: {$meeting['meeting_type']}"
                );

                $db->commit();
                jsonResponse(true, 'Meeting completed and report saved successfully.', ['total_photos' => $totalPhotos]);
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
