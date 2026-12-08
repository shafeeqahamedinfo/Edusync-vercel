<?php
/**
 * EduSync MySQL-Backed Shared PHP Session Handler
 * Enables persistent shared sessions across stateless Vercel Docker / FrankenPHP instances.
 */
class DbSessionHandler implements SessionHandlerInterface {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    public function open(string $path, string $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read(string $id): string|false {
        try {
            $stmt = $this->db->prepare("SELECT data FROM app_sessions WHERE id = ? AND expires_at > NOW() LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? (string)$row['data'] : '';
        } catch (Throwable $e) {
            error_log('[EduSync Session Read] ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        try {
            $lifetime = (int)ini_get('session.gc_maxlifetime') ?: 86400;
            $stmt = $this->db->prepare("
                INSERT INTO app_sessions (id, data, expires_at)
                VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))
                ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)
            ");
            return $stmt->execute([$id, $data, $lifetime]);
        } catch (Throwable $e) {
            error_log('[EduSync Session Write] ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool {
        try {
            $stmt = $this->db->prepare("DELETE FROM app_sessions WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $stmt = $this->db->prepare("DELETE FROM app_sessions WHERE expires_at <= NOW()");
            $stmt->execute();
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return false;
        }
    }
}
