$ErrorActionPreference = 'Stop'
$documentRoot = Join-Path $PSScriptRoot 'public'
if (-not $env:PICKLERESERVE_PRIVATE_STORAGE) {
    $env:PICKLERESERVE_PRIVATE_STORAGE = Join-Path $env:LOCALAPPDATA 'PickleReserve\PrivateUploads'
}
$phpOptions = @('-d', 'upload_max_filesize=5M', '-d', 'post_max_size=12M')
php -r 'exit(extension_loaded("fileinfo") ? 0 : 1);'
if ($LASTEXITCODE -ne 0) {
    $phpOptions += @('-d', 'extension=fileinfo')
}
& php @phpOptions -S localhost:8000 -t $documentRoot
exit $LASTEXITCODE
