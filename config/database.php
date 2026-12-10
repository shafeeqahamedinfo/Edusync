<?php
/**
 * EduSync Database Configuration & Connection Provider
 */

if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', '3306');
if (!defined('DB_NAME')) define('DB_NAME', 'edusync_db');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');

// Configure Institution Timezone Consistently (Section 5 Requirement)
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', 'Asia/Kolkata');
date_default_timezone_set(APP_TIMEZONE);

// Auto-detect application base path (e.g. '/edu' under XAMPP htdocs, '' on root domain)
if (!defined('APP_BASE_PATH')) {
    $rawDocRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $docRoot = ($rawDocRoot !== '') ? str_replace('\\', '/', realpath($rawDocRoot) ?: '') : '';
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
    $basePath = ($docRoot !== '' && $appRoot !== '' && stripos($appRoot, $docRoot) === 0)
        ? rtrim(substr($appRoot, strlen($docRoot)), '/')
        : '/edu';
    define('APP_BASE_PATH', $basePath);
}

/**
 * Returns a singleton PDO connection
 * @return PDO
 */
function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'"
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Attempt to connect without database name if database doesn't exist yet
            try {
                $rawDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4";
                $rawPdo = new PDO($rawDsn, DB_USER, DB_PASS, $options);
                $rawPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $inner) {
                if (php_sapi_name() === 'cli') {
                    die("Database connection failed: " . $inner->getMessage() . "\n");
                } else {
                    http_response_code(500);
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Database connection failed: ' . $inner->getMessage()
                    ]);
                    exit;
                }
            }
        }
    }
    return $pdo;
}

/**
 * Uniform JSON response helper
 */
function jsonResponse(bool $success, string $message = '', array $data = [], int $statusCode = 200): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Global audit log recorder
 */
function logAudit(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void {
    try {
        $db = getDBConnection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $entityType, $entityId, $details, $ip]);
    } catch (Exception $e) {
        // Silently fail to not block primary user flow
    }
}
