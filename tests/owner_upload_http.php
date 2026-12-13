<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = sys_get_temp_dir() . '/pr-upload-' . bin2hex(random_bytes(8));
$web = $root . '/web';
$storage = $root . '/private';
mkdir($web, 0700, true);
$socket = stream_socket_server('tcp://127.0.0.1:0');
if (!$socket) throw new RuntimeException('Could not reserve a test port.');
$address = stream_socket_get_name($socket, false);
fclose($socket);

file_put_contents($web . '/index.php', '<?php require ' . var_export(dirname(__DIR__) . '/app/shared/private_storage.php', true) . ';' . <<<'PHP'

header('Content-Type: application/json');
try {
    if (isset($_FILES['receipt'])) {
        $key = storePaymentReceipt($_FILES['receipt']);
        $file = privateStoredFile($key);
        echo json_encode(['key' => $key, 'mime' => $file['mime']]);
        return;
    }

    $keys = [];
    foreach (['business_document', 'facility_document'] as $field) {
        $keys[] = storeOwnerApplicationDocument($_FILES[$field] ?? []);
    }
    echo json_encode($keys);
} catch (PrivateStorageError $error) {
    http_response_code($error->getCode());
    echo json_encode(['reason' => $error->reason, 'message' => $error->getMessage()]);
}
PHP);

function uploadRequest(string $address, array $parts): array
{
    $boundary = 'pickle-' . bin2hex(random_bytes(8));
    $body = '';
    foreach ($parts as [$field, $name, $bytes]) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n$bytes\r\n";
    }
    $body .= "--$boundary--\r\n";
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'ignore_errors' => true, 'timeout' => 10,
        'header' => "Content-Type: multipart/form-data; boundary=$boundary\r\n",
        'content' => $body,
    ]]);
    $response = file_get_contents("http://$address/", false, $context);
    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}

function runUploadServer(string $address, string $web, string $storage, bool $withFileinfo, callable $verify): void
{
    $options = $withFileinfo && !extension_loaded('fileinfo') ? ['-d', 'extension=fileinfo'] : [];
    if (!$withFileinfo) $options = ['-n'];
    $log = dirname($web) . '/server.log';
    $process = proc_open([PHP_BINARY, ...$options, '-d', 'upload_max_filesize=2M', '-d', 'post_max_size=8M',
        '-S', $address, '-t', $web],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null,
        array_replace(getenv(), ['PICKLERESERVE_PRIVATE_STORAGE' => $storage]), ['create_no_window' => true]);
    if (!is_resource($process)) throw new RuntimeException('Could not launch isolated upload server.');
    fclose($pipes[0]);
    try {
        for ($attempt = 0; $attempt < 30; ++$attempt) {
            $probe = @stream_socket_client('tcp://' . $address, $number, $message, 0.1);
            if ($probe) {
                fclose($probe);
                $verify();
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('Isolated upload server did not start: ' . file_get_contents($log));
    } finally {
        proc_terminate($process);
        proc_close($process);
    }
}

try {
    $jpeg = hex2bin('ffd8ffe000104a46494600010100000100010000ffd9');
    $same = [['business_document', 'fixture.jpg', $jpeg], ['facility_document', 'fixture.jpg', $jpeg]];
    $receipt = [['receipt', 'receipt.jpg', $jpeg]];
    runUploadServer($address, $web, $storage, false, static function () use ($address, $same, $receipt): void {
        if ((uploadRequest($address, $same)['reason'] ?? null) !== 'fileinfo_unavailable') {
            throw new RuntimeException('Missing Fileinfo must produce a specific error.');
        }
        if ((uploadRequest($address, $receipt)['reason'] ?? null) !== 'fileinfo_unavailable') {
            throw new RuntimeException('Receipt uploads must report when Fileinfo is unavailable.');
        }
    });
    runUploadServer($address, $web, $storage, true, static function () use ($address, $same, $receipt, $storage): void {
        $keys = uploadRequest($address, $same);
        if (!isset($keys[1]) || $keys[0] === $keys[1] || file_get_contents("$storage/$keys[0]") !== file_get_contents("$storage/$keys[1]")) {
            throw new RuntimeException('Same JPG must be accepted as two independently saved documents.');
        }
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGNgAAAAAgABSK+kcQAAAABJRU5ErkJggg==', true);
        $other = uploadRequest($address, [
            ['business_document', 'fixture.PNG', $png],
            ['facility_document', 'fixture.pdf', "%PDF-1.4\n%%EOF\n"],
        ]);
        if (!isset($other[1]) || !str_ends_with($other[0], '.png') || !str_ends_with($other[1], '.pdf')) {
            throw new RuntimeException('PNG and PDF documents must be accepted using their detected types.');
        }
        foreach ([
            ['bad.jpg', 'plain text', 'unsupported_mime'],
            ['bad.png', $same[0][2], 'extension_mismatch'],
            ['large.jpg', str_repeat('x', 2 * 1024 * 1024 + 1), 'upload_size_1'],
        ] as [$name, $bytes, $reason]) {
            $reply = uploadRequest($address, [['business_document', $name, $bytes], $same[1]]);
            if ($reply['reason'] !== $reason) throw new RuntimeException("Expected $reason.");
        }
        foreach ([
            [$receipt[0][1], $receipt[0][2], 'image/jpeg', '.jpg'],
            ['receipt.png', $png, 'image/png', '.png'],
            ['receipt.pdf', "%PDF-1.4\n%%EOF\n", 'application/pdf', '.pdf'],
        ] as [$name, $bytes, $mime, $extension]) {
            $stored = uploadRequest($address, [['receipt', $name, $bytes]]);
            $key = $stored['key'] ?? '';
            if (($stored['mime'] ?? null) !== $mime || !str_starts_with($key, 'payment-receipts/')
                || !str_ends_with($key, $extension) || file_get_contents("$storage/$key") !== $bytes) {
                throw new RuntimeException("The $mime receipt must be saved and readable with its detected type.");
            }
        }
        if ((uploadRequest($address, [['receipt', 'receipt.jpg', 'plain text']])['reason'] ?? null) !== 'unsupported_mime') {
            throw new RuntimeException('A receipt with unsupported content must be rejected.');
        }
    });
    runUploadServer($address, $web, $web . '/would-be-public', true, static function () use ($address, $same, $web): void {
        if ((uploadRequest($address, $same)['reason'] ?? null) !== 'storage_public_path' || is_dir($web . '/would-be-public')) {
            throw new RuntimeException('Public storage must be rejected before creation.');
        }
    });
    echo "12 real multipart storage cases passed.\n";
} finally {
    foreach (['owner-applications', 'payment-receipts'] as $category) {
        $directory = "$storage/$category";
        foreach (glob($directory . '/*') as $file) unlink($file);
        if (is_dir($directory)) rmdir($directory);
    }
    if (is_dir($storage)) rmdir($storage);
    unlink($web . '/index.php');
    if (is_file($root . '/server.log')) unlink($root . '/server.log');
    rmdir($web);
    rmdir($root);
}
