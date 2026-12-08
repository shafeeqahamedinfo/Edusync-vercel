<?php
/**
 * EduSync Persistent File Storage Service
 * Uses Vercel Blob when BLOB_READ_WRITE_TOKEN is configured, and falls back
 * seamlessly to local filesystem storage for XAMPP / single-host setups.
 */
class StorageService
{
    public static function isBlobEnabled(): bool
    {
        return envConfig('BLOB_READ_WRITE_TOKEN', '') !== '';
    }

    /**
     * Store an uploaded temp file persistently.
     *
     * @param string $tmpPath       $_FILES[...]['tmp_name']
     * @param string $relativeKey   Logical key, e.g. "uploads/materials/mat_123.pdf" or "mentor_photos/m_1_abc.jpg"
     * @param string $localFilePath Full local filesystem target path (used when Blob is disabled)
     * @param string $mimeType      Validated MIME type
     * @param int    $fileSize      File size in bytes
     * @return string               The stored relative key (or filename)
     */
    public static function storeUploadedFile(
        string $tmpPath,
        string $relativeKey,
        string $localFilePath,
        string $mimeType = 'application/octet-stream',
        int $fileSize = 0
    ): string {
        $relativeKey = ltrim(str_replace('\\', '/', $relativeKey), '/');

        if (self::isBlobEnabled()) {
            $blobUrl = self::uploadToVercelBlob($tmpPath, $relativeKey, $mimeType);
            self::saveBlobMapping($relativeKey, $blobUrl, $mimeType, $fileSize);
            return $relativeKey;
        }

        $dir = dirname($localFilePath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Failed to create local upload directory.');
        }

        if (!move_uploaded_file($tmpPath, $localFilePath)) {
            throw new RuntimeException('Failed to store uploaded file locally.');
        }

        return $relativeKey;
    }

    /**
     * Upload a local file to Vercel Blob via REST API.
     */
    private static function uploadToVercelBlob(string $tmpPath, string $relativeKey, string $mimeType): string
    {
        $token = envConfig('BLOB_READ_WRITE_TOKEN', '');
        $contents = file_get_contents($tmpPath);
        if ($contents === false) {
            throw new RuntimeException('Unable to read uploaded temporary file.');
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $relativeKey)));
        $endpoint = 'https://blob.vercel-storage.com/' . $encodedPath;

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => $contents,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'x-api-version: 7',
                'x-content-type: ' . $mimeType,
                'x-add-random-suffix: 0',
                'Content-Type: ' . $mimeType,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log("EduSync Vercel Blob upload failed ({$httpCode}): {$curlErr} {$response}");
            throw new RuntimeException('Persistent storage upload failed.');
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || empty($decoded['url'])) {
            throw new RuntimeException('Invalid response from persistent storage.');
        }

        return (string)$decoded['url'];
    }

    private static function ensureBlobTable(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        $db = getDBConnection();
        $db->exec("
            CREATE TABLE IF NOT EXISTS blob_files (
                relative_key VARCHAR(255) NOT NULL PRIMARY KEY,
                blob_url VARCHAR(500) NOT NULL,
                mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
                file_size BIGINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public static function saveBlobMapping(string $relativeKey, string $blobUrl, string $mimeType, int $fileSize): void
    {
        self::ensureBlobTable();
        $db = getDBConnection();
        $stmt = $db->prepare("
            INSERT INTO blob_files (relative_key, blob_url, mime_type, file_size)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE blob_url = VALUES(blob_url), mime_type = VALUES(mime_type), file_size = VALUES(file_size)
        ");
        $stmt->execute([$relativeKey, $blobUrl, $mimeType, $fileSize]);
    }

    public static function getBlobRecord(string $relativeKey): ?array
    {
        $relativeKey = ltrim(str_replace('\\', '/', $relativeKey), '/');
        try {
            self::ensureBlobTable();
            $db = getDBConnection();
            $stmt = $db->prepare("SELECT relative_key, blob_url, mime_type, file_size FROM blob_files WHERE relative_key = ? LIMIT 1");
            $stmt->execute([$relativeKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Stream a file either from local disk or from Vercel Blob.
     */
    public static function streamFile(
        string $relativeKey,
        string $localFilePath,
        string $fallbackMime = 'application/octet-stream',
        string $disposition = 'inline',
        ?string $downloadName = null
    ): bool {
        $relativeKey = ltrim(str_replace('\\', '/', $relativeKey), '/');
        $safeName = rawurlencode($downloadName ?: basename($relativeKey));

        $blob = self::getBlobRecord($relativeKey);
        if ($blob && !empty($blob['blob_url'])) {
            $ch = curl_init($blob['blob_url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 60,
            ]);
            $data = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($data !== false && $code >= 200 && $code < 300) {
                $mime = $blob['mime_type'] ?: $fallbackMime;
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . strlen($data));
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, max-age=3600');
                header("Content-Disposition: {$disposition}; filename=\"{$safeName}\"");
                echo $data;
                return true;
            }
        }

        if (is_file($localFilePath)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($localFilePath) ?: $fallbackMime;
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($localFilePath));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=3600');
            header("Content-Disposition: {$disposition}; filename=\"{$safeName}\"");
            readfile($localFilePath);
            return true;
        }

        return false;
    }
}
