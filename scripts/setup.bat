@echo off
REM =========================================================
REM SMART RESTAURANT POS - instalasi awal di Windows + XAMPP
REM Jalankan dengan klik dua kali atau dari Command Prompt.
REM Prasyarat: XAMPP (Apache + MySQL aktif) dan Composer.
REM =========================================================
setlocal EnableExtensions
cd /d "%~dp0.."

if "%XAMPP_DIR%"=="" set "XAMPP_DIR=C:\xampp"
set "PHP=%XAMPP_DIR%\php\php.exe"
set "MYSQL=%XAMPP_DIR%\mysql\bin\mysql.exe"

echo [1/7] Memeriksa PHP...
if not exist "%PHP%" (
    echo PHP tidak ditemukan di %PHP%.
    echo Atur variabel XAMPP_DIR, contoh: set XAMPP_DIR=D:\xampp
    goto :fail
)
"%PHP%" -r "exit(version_compare(PHP_VERSION, '8.3.0', '>=') ? 0 : 1);"
if errorlevel 1 (
    echo Laravel 13 membutuhkan PHP 8.3 atau lebih baru. Versi terpasang:
    "%PHP%" -v
    goto :fail
)

echo [2/7] Memeriksa Composer...
where composer >nul 2>nul
if errorlevel 1 (
    echo Composer belum terpasang. Unduh dari https://getcomposer.org/download/
    goto :fail
)

echo [3/7] Menyiapkan file .env...
if not exist ".env" (
    copy /Y ".env.example" ".env" >nul
    echo File .env dibuat dari .env.example. Periksa DB_USERNAME dan DB_PASSWORD bila perlu.
) else (
    echo File .env sudah ada, tidak ditimpa.
)

echo [4/7] Memasang dependensi PHP (composer install)...
call composer install --no-interaction --prefer-dist --optimize-autoloader
if errorlevel 1 goto :fail

findstr /R /C:"^APP_KEY=base64" ".env" >nul
if errorlevel 1 (
    "%PHP%" artisan key:generate --force
    if errorlevel 1 goto :fail
)

echo [5/7] Membuat database (bila belum ada)...
for /f "tokens=2 delims==" %%A in ('findstr /B /C:"DB_DATABASE=" ".env"') do set "DBNAME=%%A"
for /f "tokens=2 delims==" %%A in ('findstr /B /C:"DB_USERNAME=" ".env"') do set "DBUSER=%%A"
if "%DBNAME%"=="" set "DBNAME=smart_restaurant_pos"
if "%DBUSER%"=="" set "DBUSER=root"
if exist "%MYSQL%" (
    "%MYSQL%" -u %DBUSER% -p -e "CREATE DATABASE IF NOT EXISTS `%DBNAME%` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    if errorlevel 1 (
        echo Gagal membuat database. Pastikan MySQL di XAMPP Control Panel sudah Start.
        echo Jika user root tanpa password, cukup tekan Enter saat diminta password.
        goto :fail
    )
) else (
    echo mysql.exe tidak ditemukan. Buat database %DBNAME% secara manual lewat phpMyAdmin.
)

echo [6/7] Menjalankan migration dan seeder...
"%PHP%" artisan migrate --seed --force
if errorlevel 1 goto :fail

echo [7/7] Menautkan folder storage...
"%PHP%" artisan storage:link
"%PHP%" artisan optimize:clear >nul

echo.
echo Instalasi selesai. CATAT password Super Admin yang ditampilkan di atas
echo (jika ADMIN_INITIAL_PASSWORD di .env kosong). Jalankan scripts\start-pos.bat.
pause
exit /b 0

:fail
echo.
echo Instalasi berhenti karena galat. Lihat docs\INSTALLATION.md bagian Troubleshooting.
pause
exit /b 1
