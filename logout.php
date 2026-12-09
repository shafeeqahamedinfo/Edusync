<?php
/**
 * EduSync Unified Logout Handler
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';

logoutUser();
header("Location: /edu/login.php?logged_out=1");
exit;
