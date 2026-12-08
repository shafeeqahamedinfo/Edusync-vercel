<?php
/**
 * EduSync Persistent File Storage Service
 * - On Vercel / production (STORAGE_DRIVER=db or VERCEL=1): stores uploaded files persistently in Railway MySQL (app_uploaded_files)
 *   so files survive container restarts and redeployments, and serves them via /edu/api/storage/serve.php.
 * - On local XAMPP: stores on local disk AND optionally mirrors to DB.
 */
require_once __DIR__ . '/../config/database.php';

class StorageService {
    public static function isDbStorageEnabled(): bool {
        return (envVal('STORAGE_DRIVER') === 'db') || (envVal('VERCEL') !== null);
    }

    /**
     * Save an uploaded temp file to persistent storage (and local disk when not on read-only Vercel).
     */
    public static function saveUploadedFile(string $tmpPath, string $storageKey, string $localFullPath, string $originalName, string $mimeType, int $size): bool {
        $storageKey = ltrim(str_replace('\\', '/', $storageKey), '/');

        if (self::isDbStorageEnabled()) {
            $bytes = @file_get_contents($tmpPath);
            if ($bytes === false) {
                return false;
            }
            $db = getDBConnection();
            $stmt = $db->prepare("
                INSERT INTO app_uploaded_files (storage_key, original_filename, mime_type, file_size, content)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE original_filename = VALUES(original_filename), mime_type = VALUES(mime_type), file_size = VALUES(file_size), content = VALUES(content)
            ");
            $ok = $stmt->execute([$storageKey, mb_substr($originalName, 0, 250), $mimeType, $size, $bytes]);
            if ($ok) {
                // Also try local cache copy if writable, ignore if read-only
                $dir = dirname($localFullPath);
                if (is_dir($dir) || @mkdir($dir, 0755, true)) {
                    @file_put_contents($localFullPath, $bytes);
                }
            }
            return $ok;
        }

        $dir = dirname($localFullPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return move_uploaded_file($tmpPath, $localFullPath);
    }

    /**
     * Fetch file bytes/metadata from DB storage or local disk.
     */
    public static function getFile(string $storageKey, ?string $localFullPath = null): ?array {
        $storageKey = ltrim(str_replace('\\', '/', $storageKey), '/');

        if ($localFullPath && is_file($localFullPath)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            return [
                'mime_type' => $finfo->file($localFullPath) ?: 'application/octet-stream',
                'file_size' => filesize($localFullPath),
                'original_filename' => basename($localFullPath),
                'content'   => file_get_contents($localFullPath),
            ];
        }

        try {
            $db = getDBConnection();
            $stmt = $db->prepare("SELECT original_filename, mime_type, file_size, content FROM app_uploaded_files WHERE storage_key = ? LIMIT 1");
            $stmt->execute([$storageKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function deleteFile(string $storageKey, ?string $localFullPath = null): void {
        $storageKey = ltrim(str_replace('\\', '/', $storageKey), '/');
        if ($localFullPath && is_file($localFullPath)) {
            @unlink($localFullPath);
        }
        try {
            $db = getDBConnection();
            $db->prepare("DELETE FROM app_uploaded_files WHERE storage_key = ?")->execute([$storageKey]);
        } catch (Throwable $e) {
            // Non-fatal
        }
    }
}
