<?php

final class PrivateStorageError extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly string $reason = 'private_storage')
    {
        parent::__construct($message, $status);
    }
}

function privatePathOutsideWebRoot(string $path): bool
{
    $documentRoot = empty($_SERVER['DOCUMENT_ROOT']) ? false : realpath((string) $_SERVER['DOCUMENT_ROOT']);
    $applicationRoot = realpath(dirname(__DIR__, 2));
    $normalized = strtolower(rtrim(str_replace('\\', '/', $path), '/') . '/');
    foreach (array_filter([$documentRoot, $applicationRoot]) as $webRoot) {
        if (str_starts_with($normalized, strtolower(rtrim(str_replace('\\', '/', $webRoot), '/') . '/'))) {
            return false;
        }
    }
    return true;
}

function privateStorageRoot(): string
{
    $configured = getenv('PICKLERESERVE_PRIVATE_STORAGE');
    // Direct Windows development launches use the same per-user folder as serve.cmd.
    if ((!is_string($configured) || trim($configured) === '') && PHP_SAPI === 'cli-server' && PHP_OS_FAMILY === 'Windows') {
        $localAppData = getenv('LOCALAPPDATA');
        if (is_string($localAppData) && trim($localAppData) !== '') {
            $configured = $localAppData . DIRECTORY_SEPARATOR . 'PickleReserve' . DIRECTORY_SEPARATOR . 'PrivateUploads';
        }
    }
    if (!is_string($configured) || trim($configured) === '') {
        throw new PrivateStorageError('Private file storage is not configured.', 503, 'storage_unconfigured');
    }
    if (!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $configured)
        || preg_match('~(?:^|[\\\\/])\.{1,2}(?:[\\\\/]|$)~', $configured)) {
        throw new PrivateStorageError('Private file storage requires an absolute path.', 503, 'storage_invalid_path');
    }
    // Resolve the existing ancestor before creating anything, including through symlinks.
    $ancestor = $configured;
    $missing = [];
    while (($resolved = realpath($ancestor)) === false && dirname($ancestor) !== $ancestor) {
        array_unshift($missing, basename($ancestor));
        $ancestor = dirname($ancestor);
    }
    if ($resolved === false || !privatePathOutsideWebRoot(
        $resolved . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $missing))) {
        throw new PrivateStorageError('Private file storage must be outside the public web folder.', 503, 'storage_public_path');
    }
    if (!is_dir($configured) && !@mkdir($configured, 0700, true) && !is_dir($configured)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503, 'storage_create_failed');
    }
    $root = realpath($configured);
    if ($root === false || !is_dir($root) || !privatePathOutsideWebRoot($root)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503, 'storage_path_unavailable');
    }
    return $root;
}

function privateFileMime(string $path): string|false
{
    if (!class_exists('finfo')) {
        throw new PrivateStorageError('Document validation is unavailable because PHP Fileinfo is disabled. Contact the site administrator.', 503, 'fileinfo_unavailable');
    }
    return @(new finfo(FILEINFO_MIME_TYPE))->file($path);
}

function storePrivateUpload(array $upload, string $category): string
{
    if (!in_array($category, ['payment-receipts', 'owner-applications', 'dispute-evidence'], true)) {
        throw new PrivateStorageError('Invalid private storage category.', 400);
    }
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])
        || !is_int($upload['size'] ?? null) || $upload['size'] < 1 || $upload['size'] > 5 * 1024 * 1024) {
        throw new PrivateStorageError('Choose a receipt under 5 MB.', 400);
    }

    $mime = privateFileMime($upload['tmp_name']);
    if ($mime === false) {
        throw new PrivateStorageError('The server could not inspect the uploaded file. Please upload it again.', 503, 'fileinfo_read_failed');
    }
    $extension = match ($mime) {
        'image/jpeg' => '.jpg',
        'image/png' => '.png',
        'application/pdf' => '.pdf',
        default => throw new PrivateStorageError('Unsupported file type. Use JPG, PNG, or PDF.', 415, 'unsupported_mime'),
    };
    if ($category === 'owner-applications') {
        $name = is_string($upload['name'] ?? null) ? $upload['name'] : '';
        $supplied = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($supplied !== substr($extension, 1) && !($supplied === 'jpeg' && $extension === '.jpg')) {
            throw new PrivateStorageError('Unsupported file type. Use JPG, PNG, or PDF with a matching extension.', 415, 'extension_mismatch');
        }
    }

    $root = privateStorageRoot();
    $directory = $root . DIRECTORY_SEPARATOR . $category;
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503, 'storage_category_create_failed');
    }
    $resolvedDirectory = realpath($directory);
    if ($resolvedDirectory === false || $resolvedDirectory !== $directory
        || !privatePathOutsideWebRoot($resolvedDirectory) || !is_writable($resolvedDirectory)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503, 'storage_not_writable_or_unsafe');
    }
    $filename = bin2hex(random_bytes(32)) . $extension;
    $target = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!@move_uploaded_file($upload['tmp_name'], $target)) {
        throw new PrivateStorageError('The upload could not be saved.', 503, 'storage_move_failed');
    }
    @chmod($target, 0600);
    return $category . '/' . $filename;
}

function storePaymentReceipt(array $upload): string
{
    return storePrivateUpload($upload, 'payment-receipts');
}

function storeOwnerApplicationDocument(array $upload): string
{
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || (is_int($upload['size'] ?? null) && $upload['size'] > 5 * 1024 * 1024)) {
        $phpLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $limit = $error === UPLOAD_ERR_INI_SIZE && $phpLimit > 0 ? min(5, $phpLimit / 1048576) : 5;
        throw new PrivateStorageError("File too large. The limit is $limit MB per file.", 413, 'upload_size_' . $error);
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new PrivateStorageError('Attach both required documents.', 400, 'upload_missing');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        throw new PrivateStorageError('Upload failed on the server. Try uploading the files again.', 503,
            'upload_failed_' . (is_int($error) ? $error : 'invalid'));
    }
    if (!is_int($upload['size'] ?? null) || $upload['size'] < 1) {
        throw new PrivateStorageError('The uploaded file is empty. Choose a different file.', 400, 'upload_empty');
    }
    return storePrivateUpload($upload, 'owner-applications');
}

function privateStoredFile(string $storageKey): array
{
    if (!preg_match('/\A(payment-receipts|owner-applications|dispute-evidence)\/([a-f0-9]{64}\.(?:jpg|png|pdf))\z/', $storageKey, $parts)) {
        throw new PrivateStorageError('File not found.', 404);
    }
    $root = privateStorageRoot();
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
    $realFile = realpath($path);
    $realDirectory = realpath(dirname($path));
    $expectedDirectory = realpath($root . DIRECTORY_SEPARATOR . $parts[1]);
    if ($realFile === false || $realDirectory === false || $realDirectory !== $expectedDirectory
        || $realDirectory !== $root . DIRECTORY_SEPARATOR . $parts[1] || !privatePathOutsideWebRoot($realFile)
        || dirname($realFile) !== $realDirectory
        || !is_file($realFile) || !is_readable($realFile)) {
        throw new PrivateStorageError('File not found.', 404);
    }
    $mime = privateFileMime($realFile);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
        throw new PrivateStorageError('File not found.', 404);
    }
    return ['path' => $realFile, 'mime' => $mime];
}

function removePrivateStoredFile(string $storageKey): void
{
    try {
        $file = privateStoredFile($storageKey);
        @unlink($file['path']);
    } catch (PrivateStorageError) {
        // The database update remains authoritative if old evidence is missing.
    }
}
