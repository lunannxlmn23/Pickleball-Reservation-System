@echo off
setlocal

set "DOCUMENT_ROOT=%~dp0public"
if not defined PICKLERESERVE_PRIVATE_STORAGE set "PICKLERESERVE_PRIVATE_STORAGE=%LOCALAPPDATA%\PickleReserve\PrivateUploads"

where php >nul 2>&1
if errorlevel 1 (
    echo PHP CLI was not found in PATH.
    exit /b 1
)

set "FILEINFO_OPTION="
php -r "exit(class_exists('finfo') ? 0 : 1);" >nul 2>&1
if errorlevel 1 (
    php -d extension=fileinfo -r "exit(class_exists('finfo') ? 0 : 1);"
    if errorlevel 1 (
        echo PHP Fileinfo could not be loaded. Enable extension=fileinfo in the PHP configuration before starting PickleReserve.
        exit /b 1
    )
    set "FILEINFO_OPTION=-d extension=fileinfo"
)

php %FILEINFO_OPTION% -d upload_max_filesize=5M -d post_max_size=12M -S localhost:8000 -t "%DOCUMENT_ROOT%"
exit /b %ERRORLEVEL%
