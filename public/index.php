<?php

// The development server may dispatch missing URLs to the nearest index.php.
if (PHP_SAPI === 'cli-server'
    && !in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true)) {
    http_response_code(404);
    exit;
}

require __DIR__ . '/landing_page.php';
