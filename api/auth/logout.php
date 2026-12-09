<?php
/**
 * API: User Logout Endpoint
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

logoutUser();
jsonResponse(true, 'Logged out successfully.', ['redirect_url' => '/edu/login.php?logged_out=1']);
