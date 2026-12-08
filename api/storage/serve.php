<?php
/**
 * EduSync Authenticated Upload File Gateway
 * Serves files from local disk or Vercel Blob after verifying user authentication
 * and preventing path traversal.
 */
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/StorageService.php';

requireAuth();

$rawPath = (string)($_GET['path'] ?? '');
$rawPath = parse_url($rawPath, PHP_URL_PATH) ?: $rawPath;
$rawPath = ltrim(rawurldecode($rawPath), '/');

if (strpos($rawPath, 'edu/') === 0) {
    $rawPath = substr($rawPath, 4);
}

// Allow only whitelisted upload subdirectories and safe characters
$allowedPattern = '#^uploads/(materials|assignments|submissions|presentations|classroom_resources)/[a-zA-Z0-9._-]+$#';
if (!preg_match($allowedPattern, $rawPath) || strpos($rawPath, '..') !== false) {
    http_response_code(403);
    exit('Forbidden');
}

$localPath = realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rawPath);

if (!StorageService::streamFile($rawPath, $localPath)) {
    http_response_code(404);
    exit('File not found');
}
exit;
