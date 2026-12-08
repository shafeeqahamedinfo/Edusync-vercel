<?php
/**
 * EduSync Database Configuration & Connection Provider
 */

function envConfig(string $key, string $default = ''): string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    return $default;
}

if (!defined('DB_HOST')) define('DB_HOST', envConfig('DB_HOST', '127.0.0.1'));
if (!defined('DB_PORT')) define('DB_PORT', envConfig('DB_PORT', '3306'));
if (!defined('DB_NAME')) define('DB_NAME', envConfig('DB_NAME', 'edusync_db'));
if (!defined('DB_USER')) define('DB_USER', envConfig('DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', envConfig('DB_PASSWORD', envConfig('DB_PASS', '')));
if (!defined('DB_SSL_CA')) define('DB_SSL_CA', envConfig('DB_SSL_CA', ''));
if (!defined('DB_SSL_VERIFY')) define('DB_SSL_VERIFY', envConfig('DB_SSL_VERIFY', 'true'));
if (!defined('APP_ENV')) define('APP_ENV', envConfig('APP_ENV', in_array(DB_HOST, ['127.0.0.1', 'localhost', '::1'], true) ? 'local' : 'production'));

// Configure Institution Timezone Consistently (Section 5 Requirement)
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', envConfig('APP_TIMEZONE', 'Asia/Kolkata'));
date_default_timezone_set(APP_TIMEZONE);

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
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'"
        ];
        $sslCa = DB_SSL_CA === 'system' ? '/etc/ssl/certs/ca-certificates.crt' : DB_SSL_CA;
        if ($sslCa !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
            if (strtolower(DB_SSL_VERIFY) === 'false' && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
        }
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Attempt local auto-creation only on local dev hosts
            $isLocal = in_array(DB_HOST, ['127.0.0.1', 'localhost', '::1'], true);
            if ($isLocal) {
                try {
                    $rawDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4";
                    $rawPdo = new PDO($rawDsn, DB_USER, DB_PASS, $options);
                    $rawPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                    return $pdo;
                } catch (PDOException $inner) {
                    $e = $inner;
                }
            }
            error_log('EduSync DB connection error: ' . $e->getMessage());
            if (php_sapi_name() === 'cli') {
                die("Database connection failed: " . $e->getMessage() . "\n");
            } else {
                http_response_code(500);
                header('Content-Type: application/json');
                $publicMsg = (APP_ENV === 'production')
                    ? 'Database connection unavailable. Please try again later.'
                    : ('Database connection failed: ' . $e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => $publicMsg
                ]);
                exit;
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
