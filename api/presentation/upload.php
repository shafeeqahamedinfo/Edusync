<?php
/**
 * API: Upload Presentation (PPT / PPTX / PDF) and Provision Slides
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$title       = trim($_POST['title'] ?? '');
$subjectId   = (int)($_POST['subject_id'] ?? 0);
$totalSlides = max(1, (int)($_POST['total_slides'] ?? 5));

if (empty($title) || !$subjectId) {
    jsonResponse(false, 'Title and Subject are required.', [], 400);
}

$uploadedFile = $_FILES['presentation_file'] ?? null;
$filePath = '';
$fileName = '';
$fileType = 'application/pdf';

function getPdfPageCount($path) {
    if (!file_exists($path)) return 1;
    $content = @file_get_contents($path);
    if (!$content) return 1;
    if (preg_match('/\/Count\s+(\d+)/', $content, $m)) {
        $c = (int)$m[1];
        if ($c > 0 && $c < 2000) return $c;
    }
    if (preg_match_all('/\/Type\s*\/Page[^s]/i', $content, $m)) {
        $c = count($m[0]);
        if ($c > 0) return $c;
    }
    return 1;
}

function getPptxSlideCount($path) {
    if (!file_exists($path) || !class_exists('ZipArchive')) return 1;
    $zip = new ZipArchive();
    if ($zip->open($path) === true) {
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('#^ppt/slides/slide\d+\.xml$#i', $zip->getNameIndex($i))) {
                $count++;
            }
        }
        $zip->close();
        if ($count > 0) return $count;
    }
    return 1;
}

$uploadDir = __DIR__ . '/../../uploads/presentations/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

if ($uploadedFile && $uploadedFile['error'] === UPLOAD_ERR_OK) {
    $origName = basename($uploadedFile['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowed = ['pdf', 'ppt', 'pptx'];

    if (!in_array($ext, $allowed)) {
        jsonResponse(false, 'Invalid file type. Allowed formats: PPT, PPTX, PDF.', [], 400);
    }

    $safeName = 'pres_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $uploadDir . $safeName;

    if (move_uploaded_file($uploadedFile['tmp_name'], $target)) {
        $filePath = 'uploads/presentations/' . $safeName;
        $fileName = $origName;
        $fileType = substr($uploadedFile['type'] ?: ('application/' . $ext), 0, 150);

        // Auto-detect real page/slide count
        if ($ext === 'pdf') {
            $detected = getPdfPageCount($target);
            if ($detected > 0) $totalSlides = $detected;
        } elseif ($ext === 'pptx') {
            $detected = getPptxSlideCount($target);
            if ($detected > 0) $totalSlides = $detected;
        }
    } else {
        jsonResponse(false, 'Failed to save presentation file.', [], 500);
    }
} else {
    // Generate an interactive presentation bundle if no physical file was uploaded
    $fileName = 'Interactive_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $title) . '.edupres';
    $filePath = 'uploads/presentations/' . $fileName;
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("INSERT INTO presentation_files (faculty_id, subject_id, title, file_name, file_path, file_type, total_slides, status) 
                          VALUES (?, ?, ?, ?, ?, ?, ?, 'ready')");
    $stmt->execute([$facultyId, $subjectId, $title, $fileName, $filePath, $fileType, $totalSlides]);
    $presentationId = (int)$db->lastInsertId();

    // Create interactive slides
    $slideStmt = $db->prepare("INSERT INTO presentation_slides (presentation_id, slide_number, title, content_text, image_path, notes) VALUES (?, ?, ?, ?, ?, ?)");
    
    // Check if custom slide content was sent
    $slidesJson = $_POST['slides_json'] ?? null;
    $slidesList = $slidesJson ? json_decode($slidesJson, true) : null;

    if (!empty($slidesList) && is_array($slidesList)) {
        foreach ($slidesList as $idx => $s) {
            $num = $idx + 1;
            $sTitle = $s['title'] ?? "Slide $num";
            $sText  = $s['content'] ?? "";
            $sNotes = $s['notes'] ?? "";
            $slideStmt->execute([$presentationId, $num, $sTitle, $sText, $filePath, $sNotes]);
        }
        $totalSlides = count($slidesList);
        $db->prepare("UPDATE presentation_files SET total_slides = ? WHERE id = ?")->execute([$totalSlides, $presentationId]);
    } else {
        // Create document slides
        for ($i = 1; $i <= $totalSlides; $i++) {
            $sTitle = htmlspecialchars($title) . " - Page $i of $totalSlides";
            $sText = "Document Page $i of $totalSlides\nSource file: " . htmlspecialchars($fileName);
            $sNotes = "Teaching notes for slide $i. Explain key concepts and answer student questions.";
            $slideStmt->execute([$presentationId, $i, $sTitle, $sText, $filePath, $sNotes]);
        }
    }

    logAudit($user['id'], 'UPLOAD_PRESENTATION', 'presentation_files', $presentationId, "Uploaded presentation $title with $totalSlides slides ($fileName)");

    jsonResponse(true, 'Presentation uploaded and slides prepared successfully.', [
        'presentation_id' => $presentationId,
        'title'           => $title,
        'file_name'       => $fileName,
        'file_path'       => $filePath,
        'file_type'       => $fileType,
        'total_slides'    => $totalSlides
    ]);
} catch (Exception $e) {
    jsonResponse(false, 'Database error: ' . $e->getMessage(), [], 500);
}
