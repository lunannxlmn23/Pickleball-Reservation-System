<?php

final class PrivateStorageError extends RuntimeException {}

function privateStorageRoot(): string
{
    $configured = getenv('PICKLERESERVE_PRIVATE_STORAGE');
    if (!is_string($configured) || trim($configured) === '') {
        throw new PrivateStorageError('Private file storage is not configured.', 503);
    }

    if (!is_dir($configured) && !mkdir($configured, 0700, true) && !is_dir($configured)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503);
    }
    $root = realpath($configured);
    if ($root === false) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503);
    }

    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot !== false) {
        $rootNormalized = strtolower(rtrim(str_replace('\\', '/', $root), '/') . '/');
        $documentNormalized = strtolower(rtrim(str_replace('\\', '/', $documentRoot), '/') . '/');
        if ($rootNormalized === $documentNormalized || str_starts_with($rootNormalized, $documentNormalized)) {
            throw new PrivateStorageError('Private file storage must be outside the public web folder.', 503);
        }
    }
    return $root;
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

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    $extension = match ($mime) {
        'image/jpeg' => '.jpg',
        'image/png' => '.png',
        'application/pdf' => '.pdf',
        default => throw new PrivateStorageError('Receipts must be a JPG, PNG, or PDF file.', 400),
    };

    $root = privateStorageRoot();
    $directory = $root . DIRECTORY_SEPARATOR . $category;
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new PrivateStorageError('Private file storage is unavailable.', 503);
    }
    $filename = bin2hex(random_bytes(32)) . $extension;
    $target = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($upload['tmp_name'], $target)) {
        throw new PrivateStorageError('The receipt could not be saved.', 503);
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
        || !is_file($realFile) || !is_readable($realFile)) {
        throw new PrivateStorageError('File not found.', 404);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($realFile);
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
