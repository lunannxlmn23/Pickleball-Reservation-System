$ErrorActionPreference = 'Stop'
$documentRoot = Join-Path $PSScriptRoot 'public'
& php -S localhost:8000 -t $documentRoot
exit $LASTEXITCODE
