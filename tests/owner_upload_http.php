<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = sys_get_temp_dir() . '/pr-upload-' . bin2hex(random_bytes(8));
$web = $root . '/web';
$storage = $root . '/private';
mkdir($web, 0700, true);
mkdir($root . '/app/admin', 0700, true);
mkdir($root . '/app/shared', 0700, true);
mkdir($web . '/admin', 0700, true);
$repo = dirname(__DIR__);
copy($repo . '/public/admin/application_document.php', $web . '/admin/application_document.php');
copy($repo . '/app/shared/auth.php', $root . '/app/shared/auth.php');
copy($repo . '/app/shared/request_path.php', $root . '/app/shared/request_path.php');
file_put_contents($root . '/app/shared/private_storage.php', '<?php require_once ' . var_export($repo . '/app/shared/private_storage.php', true) . ';');
file_put_contents($root . '/app/admin/admin_data.php', <<<'PHP'
<?php
require_once __DIR__ . '/../shared/auth.php';
class AdminError extends RuntimeException {}
function adminId(mixed $value): int { return (int) $value; }
function adminSessionId(): int { return $_SESSION['user_id']; }
function adminDb(): object { return new stdClass(); }
function adminAccount(object $db, int $id): void {}
function adminCompleteApplication(): string { return 'TRUE'; }
function adminRows(object $db, string $query, array $params): array
{
    $manifest = json_decode(file_get_contents(__DIR__ . '/../../documents.json'), true);
    return isset($manifest[$params[0]]) ? [$manifest[$params[0]]] : [];
}
// Synthetic sessions for the isolated server. The actual endpoint checks the role.
startAuthSession();
$role = $_SERVER['HTTP_X_FIXTURE_ROLE'] ?? null;
$_SESSION = $role ? ['user_id' => 1, 'role' => $role] : [];
PHP);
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

function documentRequest(string $address, int $id, string $mode, string $role = 'admin'): array
{
    $context = stream_context_create(['http' => ['header' => "X-Fixture-Role: $role\r\n", 'ignore_errors' => true, 'timeout' => 10]]);
    $body = file_get_contents("http://$address/admin/application_document.php?id=$id&mode=$mode", false, $context);
    return [implode("\n", $http_response_header ?? []), $body];
}

function runUploadServer(string $address, string $web, string $storage, bool $withFileinfo, callable $verify): void
{
    $options = $withFileinfo && !extension_loaded('fileinfo') ? ['-d', 'extension=fileinfo'] : [];
    if (!$withFileinfo) $options = ['-n'];
    $log = dirname($web) . '/server.log';
    $process = proc_open([PHP_BINARY, ...$options, '-d', 'upload_max_filesize=2M', '-d', 'post_max_size=8M',
        '-d', 'session.save_path=' . dirname($web),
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
        file_put_contents(dirname($storage) . '/documents.json', json_encode([
            1 => ['document_type' => 'business', 'storage_key' => $other[0]],
            2 => ['document_type' => 'facility', 'storage_key' => $other[1]],
            3 => ['document_type' => 'facility', 'storage_key' => 'owner-applications/' . str_repeat('c', 64) . '.pdf'],
        ], JSON_THROW_ON_ERROR));
        foreach ([1 => ['image/png', $png, 'business-document-1.png'], 2 => ['application/pdf', "%PDF-1.4\n%%EOF\n", 'facility-document-2.pdf']]
            as $id => [$mime, $bytes, $name]) {
            foreach (['preview' => 'inline', 'download' => 'attachment'] as $mode => $disposition) {
                [$headers, $body] = documentRequest($address, $id, $mode);
                if ($body !== $bytes || !str_contains($headers, "Content-Type: $mime")
                    || !str_contains($headers, "Content-Disposition: $disposition; filename=\"$name\"")
                    || !str_contains($headers, 'Cache-Control: private, no-store')) {
                    throw new RuntimeException("Uploaded $mime must round-trip through the Admin document endpoint ($mode). "
                        . strtok($headers, "\n") . ' Response bytes: ' . strlen((string) $body));
                }
            }
        }
        foreach ([[3, 'admin', 404], [9, 'admin', 404], [1, 'owner', 403], [1, '', 403]] as [$id, $role, $code]) {
            [$headers, $body] = documentRequest($address, $id, 'preview', $role);
            if (!str_contains($headers, " $code ") || str_contains($body, $storage)) {
                throw new RuntimeException('Document endpoint returned an unexpected status or exposed storage details.');
            }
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
    runUploadServer($address, $web, $web . '/would-be-public', true, static function () use ($address): void {
        [$headers, $body] = documentRequest($address, 1, 'preview');
        if (!str_contains($headers, ' 503 ') || $body !== 'Document storage is temporarily unavailable.') {
            throw new RuntimeException('Unavailable storage must produce a usable document error.');
        }
    });
    runUploadServer($address, $web, $storage, false, static function () use ($address): void {
        [$headers, $body] = documentRequest($address, 1, 'preview');
        if (!str_contains($headers, ' 503 ') || !str_contains($headers, 'X-Document-Error: fileinfo-unavailable')
            || !str_contains($body, 'serve.cmd')) {
            throw new RuntimeException('A server without Fileinfo must report a specific configuration error.');
        }
    });
    echo "Multipart storage, Admin document preview and download, and document error checks passed.\n";
} finally {
    foreach (['owner-applications', 'payment-receipts'] as $category) {
        $directory = "$storage/$category";
        foreach (glob($directory . '/*') as $file) unlink($file);
        if (is_dir($directory)) rmdir($directory);
    }
    if (is_dir($storage)) rmdir($storage);
    unlink($web . '/index.php');
    unlink($web . '/admin/application_document.php');
    unlink($root . '/app/admin/admin_data.php');
    unlink($root . '/app/shared/auth.php');
    unlink($root . '/app/shared/request_path.php');
    unlink($root . '/app/shared/private_storage.php');
    if (is_file($root . '/documents.json')) unlink($root . '/documents.json');
    rmdir($web . '/admin');
    rmdir($root . '/app/admin');
    rmdir($root . '/app/shared');
    rmdir($root . '/app');
    foreach (glob($root . '/sess_*') as $sessionFile) unlink($sessionFile);
    if (is_file($root . '/server.log')) unlink($root . '/server.log');
    rmdir($web);
    rmdir($root);
}
