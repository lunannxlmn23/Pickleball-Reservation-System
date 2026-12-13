<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

foreach (['', 'production', 'test', 'development'] as $environment) {
    $command = [PHP_BINARY, '-n', __DIR__ . '/seed_admin_demo.php', '--confirm-disposable', sys_get_temp_dir(), 'pickleball_reservation', '19363'];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        array_replace(getenv(), ['PICKLERESERVE_ENV' => $environment]));
    if (!is_resource($process)) throw new RuntimeException('Could not run seed guard test.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $expected = in_array($environment, ['test', 'development'], true) ? 'Usage:' : 'Set PICKLERESERVE_ENV';
    if (proc_close($process) !== 2 || $output !== '' || !str_contains($errors, $expected)) {
        throw new RuntimeException('Seed guard failed for environment ' . var_export($environment, true));
    }
}
echo "4 seed guard cases passed.\n";
