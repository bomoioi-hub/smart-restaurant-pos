@echo off
REM =========================================================
REM Backup database sekarang (dipakai juga oleh jadwal harian).
REM File tersimpan di storage\app\backups dan TIDAK dikirim ke GitHub.
REM Backup lebih lama dari 30 file terbaru dihapus otomatis (--prune).
REM =========================================================
setlocal
cd /d "%~dp0.."
if "%XAMPP_DIR%"=="" set "XAMPP_DIR=C:\xampp"
set "PHP=%XAMPP_DIR%\php\php.exe"
if not exist "%PHP%" (
    echo PHP tidak ditemukan di %PHP%. Atur variabel XAMPP_DIR.
    exit /b 1
)
"%PHP%" artisan pos:backup --type=scheduled --prune=30 >> "storage\logs\backup.log" 2>&1
exit /b %ERRORLEVEL%
