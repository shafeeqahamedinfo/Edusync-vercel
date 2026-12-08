<?php
/**
 * EduSync Database Configuration & Connection Provider
 * Supports local XAMPP MySQL and Railway MySQL via Vercel Environment Variables.
 */

if (!function_exists('envVal')) {
    function envVal(string $key, ?string $default = null): ?string {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }
        return $default;
    }
}

$isProduction = (envVal('VERCEL') !== null) || (envVal('APP_ENV') === 'production');

if (!defined('DB_HOST'))    define('DB_HOST', envVal('DB_HOST', '127.0.0.1'));
if (!defined('DB_PORT'))    define('DB_PORT', envVal('DB_PORT', '3306'));
if (!defined('DB_NAME'))    define('DB_NAME', envVal('DB_NAME', 'edusync_db'));
if (!defined('DB_USER'))    define('DB_USER', envVal('DB_USER', 'root'));
if (!defined('DB_PASS'))    define('DB_PASS', envVal('DB_PASSWORD', envVal('DB_PASS', '')));
if (!defined('DB_CHARSET')) define('DB_CHARSET', envVal('DB_CHARSET', 'utf8mb4'));

// Configure Institution Timezone Consistently
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', envVal('APP_TIMEZONE', 'Asia/Kolkata'));
date_default_timezone_set(APP_TIMEZONE);

/**
 * Returns a singleton PDO connection
 * @return PDO
 */
function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET . " COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'"
        ];

        $sslCa = envVal('DB_SSL_CA');
        if ($sslCa && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        } elseif (envVal('DB_SSL_MODE') === 'REQUIRED' && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            $isProd = (envVal('VERCEL') !== null) || (envVal('APP_ENV') === 'production');
            if (!$isProd) {
                // Local dev convenience only: auto-create database if missing
                try {
                    $rawDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET;
                    $rawPdo = new PDO($rawDsn, DB_USER, DB_PASS, $options);
                    $rawPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                    return $pdo;
                } catch (PDOException $inner) {
                    $e = $inner;
                }
            }

            error_log('[EduSync DB Error] ' . $e->getMessage());
            if (php_sapi_name() === 'cli') {
                die("Database connection failed.\n");
            }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'message' => $isProd ? 'Database service temporarily unavailable.' : ('Database connection failed: ' . $e->getMessage())
            ]);
            exit;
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
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ip = trim(explode(',', (string)$ip)[0]);
        $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $entityType, $entityId, $details, mb_substr($ip, 0, 45)]);
    } catch (Exception $e) {
        // Non-blocking audit fallback
    }
}
