<?php
/**
 * EduSync Persistent Uploaded File Server
 * Serves files from local disk or Railway MySQL (app_uploaded_files) for authenticated users.
 */
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/StorageService.php';

$user = requireAuth();
$key = trim((string)($_GET['key'] ?? ''));
if ($key === '' || strpos($key, '..') !== false) {
    http_response_code(400);
    exit('Invalid file key');
}

// Restrict private mentor photos to /api/mentor/photo.php
if (strpos($key, 'mentor_photos/') === 0) {
    http_response_code(403);
    exit('Forbidden');
}

$relKey = preg_replace('#^uploads/#', '', ltrim($key, '/'));
$localPath = __DIR__ . '/../../uploads/' . $relKey;
$file = StorageService::getFile('uploads/' . $relKey, $localPath);
if (!$file) {
    http_response_code(404);
    exit('File not found');
}

header('Content-Type: ' . $file['mime_type']);
header('Content-Length: ' . $file['file_size']);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . rawurlencode($file['original_filename']) . '"');
echo $file['content'];
exit;
