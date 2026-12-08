<?php
/**
 * EduSync MySQL-Backed PHP Session Handler
 * Enables stateless horizontal scaling on Vercel containers while preserving
 * standard $_SESSION behavior across cold starts and multiple instances.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    private PDO $db;
    private int $ttl;

    public function __construct(PDO $db, int $ttl = 86400)
    {
        $this->db = $db;
        $this->ttl = $ttl;
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS php_sessions (
                id VARCHAR(128) NOT NULL PRIMARY KEY,
                data MEDIUMBLOB NOT NULL,
                expires_at INT UNSIGNED NOT NULL,
                INDEX idx_php_sessions_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $stmt = $this->db->prepare("SELECT data FROM php_sessions WHERE id = ? AND expires_at >= ? LIMIT 1");
        $stmt->execute([$id, time()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? (string)$row['data'] : '';
    }

    public function write(string $id, string $data): bool
    {
        $expires = time() + $this->ttl;
        $stmt = $this->db->prepare("
            INSERT INTO php_sessions (id, data, expires_at)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)
        ");
        return $stmt->execute([$id, $data, $expires]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM php_sessions WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->db->prepare("DELETE FROM php_sessions WHERE expires_at < ?");
        $stmt->execute([time()]);
        return $stmt->rowCount();
    }
}

/**
 * Initializes secure PHP session settings and registers MySQL session storage
 * when SESSION_DRIVER=database (or automatically in production).
 */
function initEduSyncSession(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $driver = envConfig('SESSION_DRIVER', APP_ENV === 'production' ? 'database' : 'file');
    if ($driver === 'database' && php_sapi_name() !== 'cli') {
        try {
            $handler = new DbSessionHandler(getDBConnection(), 86400);
            session_set_save_handler($handler, true);
        } catch (Throwable $e) {
            error_log('EduSync DB session init fallback to file: ' . $e->getMessage());
        }
    }

    session_start();
}
