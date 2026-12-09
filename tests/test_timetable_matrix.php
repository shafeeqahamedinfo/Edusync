<?php
/**
 * Test rendering of student and admin institutional timetable
 */
$cookieFile = tempnam(sys_get_temp_dir(), 'test_tt_');

function httpGet($url, $cookieFile) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

function httpPost($url, $data, $cookieFile) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

// 1. Student Test
echo "--- Testing Student Timetable Page ---\n";
$studLogin = httpPost('http://localhost/edu/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $cookieFile);
$studPage = httpGet('http://localhost/edu/student/timetable.php', $cookieFile);

$checks = [
    'Time Table',
    'B.E(CSE)',
    'Semester',
    'B Batch',
    '[From 22.07.2026 to Semester End]',
    '08.30',
    '10.40',
    '12.40',
    '01.30',
    '03.30',
    '22ETHS701',
    'Engineering Ethics',
    '22CSPC702',
    'Embedded Systems and Internet of Things (IoT)',
    '22CSPE703',
    '22CSPE704',
    '22CSOE705',
    '22CSCP706',
    '22ETIT707',
    'P & T',
    'Annamalainagar',
    'Dept. of Computer Science'
];

foreach ($checks as $c) {
    if (strpos($studPage, $c) !== false) {
        echo "✓ Found: '$c'\n";
    } else {
        echo "✕ Missing: '$c'\n";
        exit(1);
    }
}

// 2. Admin Test
echo "\n--- Testing Admin Timetable Page ---\n";
$adminCookie = tempnam(sys_get_temp_dir(), 'test_admin_tt_');
$adminLogin = httpPost('http://localhost/edu/api/auth/login.php', ['username' => 'admin', 'password' => 'admin123'], $adminCookie);
$adminPage = httpGet('http://localhost/edu/admin/timetable.php', $adminCookie);

foreach ($checks as $c) {
    if (strpos($adminPage, $c) !== false) {
        echo "✓ Admin Found: '$c'\n";
    } else {
        echo "✕ Admin Missing: '$c'\n";
        exit(1);
    }
}

// 3. Faculty Test
echo "\n--- Testing Faculty Timetable Page ---\n";
$facCookie = tempnam(sys_get_temp_dir(), 'test_fac_tt_');
$facLogin = httpPost('http://localhost/edu/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $facCookie);
$facPage = httpGet('http://localhost/edu/faculty/timetable.php', $facCookie);

foreach ($checks as $c) {
    if (strpos($facPage, $c) !== false) {
        echo "✓ Faculty Found: '$c'\n";
    } else {
        echo "✕ Faculty Missing: '$c'\n";
        exit(1);
    }
}

@unlink($cookieFile);
@unlink($adminCookie);
@unlink($facCookie);
echo "\nALL TIMETABLE INSTITUTIONAL MATRIX CHECKS PASSED SUCCESSFULLY ACROSS ALL PAGES (STUDENT, FACULTY, ADMIN)!\n";
