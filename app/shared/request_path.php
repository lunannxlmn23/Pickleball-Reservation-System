<?php

// Each PHP entry point has a file URL. Extra path segments change how browsers
// resolve relative stylesheets, links, and forms.
if (($_SERVER['PATH_INFO'] ?? '') !== '') {
    http_response_code(404);
    exit;
}
