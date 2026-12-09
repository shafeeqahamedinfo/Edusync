<?php
require_once __DIR__ . '/../services/AttendanceService.php';
$c = new ReflectionClass('AttendanceService');
foreach (['startPeriodSession', 'manualSaveAttendance', 'closePeriodSession'] as $mName) {
    $m = $c->getMethod($mName);
    echo "=== Method: $mName ===\n";
    foreach ($m->getParameters() as $p) {
        echo "  " . ($p->hasType() ? $p->getType() . ' ' : '') . '$' . $p->getName() . ($p->isOptional() ? ' = optional' : '') . "\n";
    }
}
