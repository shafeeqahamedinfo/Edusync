<?php
require_once __DIR__ . '/../services/AttendanceService.php';
$c = new ReflectionClass('AttendanceService');
$m = $c->getMethod('manualSaveAttendance');
$lines = file($m->getFileName());
for ($i = $m->getStartLine() - 1; $i < $m->getEndLine(); $i++) {
    echo ($i + 1) . ": " . $lines[$i];
}
