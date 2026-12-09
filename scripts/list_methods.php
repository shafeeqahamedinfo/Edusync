<?php
require_once __DIR__ . '/../services/AttendanceService.php';
$c = new ReflectionClass('AttendanceService');
foreach ($c->getMethods() as $m) {
    echo $m->getName() . "\n";
}
