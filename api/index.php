<?php
/**
 * EduSync Vercel Serverless Front-Controller Router
 * Maps both `/edu/<route>` and `/<route>` to the corresponding PHP entry file
 * while blocking direct access to internal directories.
 */

$projectRoot = realpath(__DIR__ . '/..');
if ($projectRoot === false) {
    http_response_code(500);
    echo 'Project root resolution failed.';
    exit;
}

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '/';

// Strip `/edu` base prefix when hosted at Vercel root
if ($path === '/edu' || $path === '/edu/') {
    $path = '/';
} elseif (strpos($path, '/edu/') === 0) {
    $path = substr($path, 4);
}

$relativePath = ltrim($path, '/');
if ($relativePath === '') {
    $relativePath = 'index.php';
}

// Block sensitive/internal directories from direct web execution
$blockedPrefixes = [
    'config/',
    'middleware/',
    'services/',
    'includes/',
    'database/',
    'scripts/',
    'tests/',
    'cron/',
    'storage/',
    '.git/',
];

$normalizedCheck = str_replace('\\', '/', $relativePath);
foreach ($blockedPrefixes as $prefix) {
    if (stripos($normalizedCheck, $prefix) === 0) {
        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }
}

// Prevent self-recursion
if (strcasecmp($normalizedCheck, 'api/index.php') === 0) {
    $relativePath = 'index.php';
}

$candidate = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
if (is_dir($candidate)) {
    $candidate = rtrim($candidate, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index.php';
}

$resolved = realpath($candidate);
$rootPrefix = rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

if (
    $resolved === false ||
    strpos($resolved, $rootPrefix) !== 0 ||
    !is_file($resolved) ||
    strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) !== 'php'
) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

// Normalize script metadata so active navigation & relative paths behave like XAMPP
$resolvedRel = '/' . str_replace('\\', '/', substr($resolved, strlen($rootPrefix)));
$_SERVER['SCRIPT_FILENAME'] = $resolved;
$_SERVER['SCRIPT_NAME'] = '/edu' . $resolvedRel;
$_SERVER['PHP_SELF'] = '/edu' . $resolvedRel;

if (ob_get_level() === 0) {
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        ob_start('ob_gzhandler');
    } else {
        ob_start();
    }
}

// Persist PHP sessions in MySQL on Vercel serverless containers
$sessionHandlerFile = $projectRoot . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'DatabaseSessionHandler.php';
if (is_file($sessionHandlerFile)) {
    require_once $sessionHandlerFile;
    if (function_exists('registerVercelDatabaseSessionHandler')) {
        registerVercelDatabaseSessionHandler();
    }
}

chdir(dirname($resolved));
require $resolved;
