<?php
/**
 * EduSync MySQL-backed PHP Session Handler for Serverless Hosting (Vercel)
 * Ensures login sessions persist reliably across ephemeral serverless containers.
 */

class DatabaseSessionHandler implements SessionHandlerInterface
{
    private PDO $db;
    private bool $tableReady = false;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function ensureTable(): void
    {
        if ($this->tableReady) {
            return;
        }
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS `php_sessions` (
                `id` VARCHAR(128) NOT NULL PRIMARY KEY,
                `data` MEDIUMBLOB NOT NULL,
                `updated_at` INT UNSIGNED NOT NULL,
                INDEX `idx_php_sessions_updated` (`updated_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->tableReady = true;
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
        try {
            $stmt = $this->db->prepare("SELECT `data` FROM `php_sessions` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? (string)$row['data'] : '';
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {
                $this->ensureTable();
                return '';
            }
            return '';
        } catch (Throwable $e) {
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO `php_sessions` (`id`, `data`, `updated_at`) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `updated_at` = VALUES(`updated_at`)"
            );
            return $stmt->execute([$id, $data, time()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {
                try {
                    $this->ensureTable();
                    $stmt = $this->db->prepare(
                        "INSERT INTO `php_sessions` (`id`, `data`, `updated_at`) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `updated_at` = VALUES(`updated_at`)"
                    );
                    return $stmt->execute([$id, $data, time()]);
                } catch (Throwable $inner) {
                    return false;
                }
            }
            return false;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $this->ensureTable();
            $stmt = $this->db->prepare("DELETE FROM `php_sessions` WHERE `id` = ?");
            return $stmt->execute([$id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $this->ensureTable();
            $cutoff = time() - $max_lifetime;
            $stmt = $this->db->prepare("DELETE FROM `php_sessions` WHERE `updated_at` < ?");
            $stmt->execute([$cutoff]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return false;
        }
    }
}

function registerVercelDatabaseSessionHandler(): void
{
    static $registered = false;
    if ($registered || session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $isServerless = getenv('VERCEL')
        || getenv('VERCEL_ENV')
        || getenv('USE_DB_SESSIONS')
        || !empty($_SERVER['VERCEL'])
        || !empty($_ENV['VERCEL'])
        || is_dir('/var/task');
    if (!$isServerless) {
        return;
    }
    try {
        require_once __DIR__ . '/../config/database.php';
        $db = getDBConnection();
        $handler = new DatabaseSessionHandler($db);
        session_set_save_handler($handler, true);
        $registered = true;
    } catch (Throwable $e) {
        // Fall back to default PHP session handler if DB is not yet configured
    }
}
