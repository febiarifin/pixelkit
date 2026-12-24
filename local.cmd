@echo off
setlocal
cd /d "%~dp0"
php -m | findstr /ix "pdo_sqlite" >nul
if errorlevel 1 set "PHP_INI_SCAN_DIR=%PHP_INI_SCAN_DIR%;%CD%\config\php"
if /i "%~1"=="setup" goto setup
if "%~1"=="" (
    php artisan serve --host=127.0.0.1 --port=8013
) else (
    php artisan %*
)
exit /b %errorlevel%

:setup
if exist "storage\framework\composer.phar" (
    php storage\framework\composer.phar run setup
) else (
    call composer run setup
)
exit /b %errorlevel%
