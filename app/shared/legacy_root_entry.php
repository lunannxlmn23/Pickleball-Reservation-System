<?php

declare(strict_types=1);

$publicRoot = realpath(dirname(__DIR__, 2) . '/public');
if ($publicRoot === false || !is_dir($publicRoot)) {
    http_response_code(500);
    echo 'Application public directory is missing.';
    exit;
}

// Under Apache/XAMPP without mod_rewrite, send root visits cleanly into public/
// so all relative asset and page links resolve consistently.
if (PHP_SAPI !== 'cli-server') {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $target = 'public/' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $target, true, 302);
    exit;
}

$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$rawPath = parse_url($rawUri, PHP_URL_PATH);
$uriPath = is_string($rawPath) ? rawurldecode($rawPath) : '/';

if ($uriPath === '' || str_contains($uriPath, "\0") || str_contains($uriPath, '\\')) {
    http_response_code(404);
    exit;
}

// If someone visits /public/... while serving from the repo root, redirect to the clean URL.
if ($uriPath === '/public' || str_starts_with($uriPath, '/public/')) {
    $clean = substr($uriPath, 7);
    if ($clean === '' || $clean === '/index.php') {
        $clean = '/';
    }
    $query = parse_url($rawUri, PHP_URL_QUERY);
    header('Location: ' . $clean . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 302);
    exit;
}

// Map root and /index.php directly to the landing page.
$resolvedUri = ($uriPath === '/' || $uriPath === '/index.php') ? '/landing_page.php' : $uriPath;

// Explicitly block internal directories if accessed directly in router mode.
if (preg_match('#^/(app|config|cron|database|docs|tests|\.)(/|$)#i', $resolvedUri)) {
    http_response_code(404);
    exit;
}

$candidate = realpath($publicRoot . $resolvedUri);
if ($candidate !== false && is_dir($candidate)) {
    $candidate = realpath($candidate . DIRECTORY_SEPARATOR . 'index.php');
}

$publicPrefix = rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
if ($candidate === false || !is_file($candidate) || !str_starts_with($candidate, $publicPrefix)) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
if ($ext === 'php') {
    $_SERVER['SCRIPT_FILENAME'] = $candidate;
    $_SERVER['SCRIPT_NAME'] = $resolvedUri;
    $_SERVER['PHP_SELF'] = $resolvedUri;
    $_SERVER['PATH_INFO'] = '';
    chdir(dirname($candidate));
    require $candidate;
    exit;
}

$mimeTypes = [
    'css' => 'text/css; charset=UTF-8',
    'js' => 'application/javascript; charset=UTF-8',
    'mjs' => 'application/javascript; charset=UTF-8',
    'json' => 'application/json; charset=UTF-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'ico' => 'image/x-icon',
    'woff' => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf' => 'font/ttf',
    'pdf' => 'application/pdf',
];

if (!isset($mimeTypes[$ext])) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeTypes[$ext]);
header('Content-Length: ' . (string) filesize($candidate));
readfile($candidate);
exit;
