$ErrorActionPreference = 'Stop'
$documentRoot = Join-Path $PSScriptRoot 'public'
if (-not $env:PICKLERESERVE_PRIVATE_STORAGE) {
    $env:PICKLERESERVE_PRIVATE_STORAGE = Join-Path $env:LOCALAPPDATA 'PickleReserve\PrivateUploads'
}
$phpOptions = @('-d', 'upload_max_filesize=5M', '-d', 'post_max_size=12M')
$php = (Get-Command php -CommandType Application).Source
$checkFileinfo = "exit(class_exists('finfo') ? 0 : 1);"
& $php -r $checkFileinfo
if ($LASTEXITCODE -ne 0) {
    $phpOptions += @('-d', 'extension=fileinfo')
    & $php @phpOptions -r $checkFileinfo
    if ($LASTEXITCODE -ne 0) {
        throw 'PHP Fileinfo could not be loaded. Enable extension=fileinfo in the PHP configuration before starting PickleReserve.'
    }
}
& $php @phpOptions -S localhost:8000 -t $documentRoot
exit $LASTEXITCODE
