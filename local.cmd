@echo off
setlocal
cd /d "%~dp0"
php -m | findstr /ix "pdo_sqlite" >nul
if errorlevel 1 set "PHP_INI_SCAN_DIR=%PHP_INI_SCAN_DIR%;%CD%\config\php"
if /i "%~1"=="setup" goto setup
if /i "%~1"=="demo" goto demo
if "%~1"=="" (
    php artisan serve --host=127.0.0.1 --port=8013
) else (
    php artisan %*
)
exit /b %errorlevel%

:demo
set "APP_ENV=local"
set "APP_CONFIG_CACHE=%CD%\bootstrap\cache\config-pixelkit-demo.php"
set "APP_NAME=PixelKit"
set "APP_LOCALE=id"
set "APP_URL=http://127.0.0.1:8014"
set "DB_URL=null"
set "DB_CONNECTION=sqlite"
set "DB_DATABASE=%CD%\database\pixelkit-demo.sqlite"
set "SESSION_DRIVER=database"
set "SESSION_CONNECTION=sqlite"
set "SESSION_COOKIE=pixelkit_demo_session"
set "CACHE_STORE=database"
set "DB_CACHE_CONNECTION=sqlite"
if not exist "%DB_DATABASE%" type nul >> "%DB_DATABASE%"
php artisan migrate --database=sqlite --no-interaction
if errorlevel 1 exit /b 1
php artisan db:seed --database=sqlite --class=DemoSeeder --no-interaction
if errorlevel 1 exit /b 1
php artisan serve --host=127.0.0.1 --port=8014 --no-reload --no-interaction
exit /b %errorlevel%

:setup
if exist "storage\framework\composer.phar" (
    php storage\framework\composer.phar run setup
) else (
    call composer run setup
)
exit /b %errorlevel%
