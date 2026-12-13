<?php

declare(strict_types=1);

if (($picklereservePublicEntry ?? false) !== true) {
    require __DIR__ . '/app/shared/legacy_root_entry.php';
    return;
}

unset($picklereservePublicEntry);

// The development server may dispatch missing URLs to the nearest index.php.
if (PHP_SAPI === 'cli-server'
    && !in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true)) {
    http_response_code(404);
    exit;
}

require __DIR__ . '/public/landing_page.php';
