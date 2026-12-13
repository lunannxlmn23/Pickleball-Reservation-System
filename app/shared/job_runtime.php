<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function reportJobFailures(string $job): void
{
    set_exception_handler(static function (Throwable $error) use ($job): never {
        fwrite(STDERR, sprintf("%s failed (%s, code %d).\n", $job, get_class($error), (int) $error->getCode()));
        exit(1);
    });
}
