<?php
$content = file_get_contents('c:/xampp/htdocs/edu/uploads/presentations/pres_1792307183_6654f1c4.pdf');
preg_match_all('/\/MediaBox\s*\[\s*([0-9\.\s]+)\]/', $content, $m);
print_r($m[1]);
