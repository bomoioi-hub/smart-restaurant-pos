@echo off
REM =========================================================
REM Menjalankan SMART RESTAURANT POS dengan server bawaan Laravel.
REM Akses dari komputer ini: http://localhost:8000
REM Akses dari tablet di jaringan yang sama: http://IP-KOMPUTER:8000
REM (izinkan port 8000 di Windows Firewall bila diminta).
REM =========================================================
setlocal
cd /d "%~dp0.."
if "%XAMPP_DIR%"=="" set "XAMPP_DIR=C:\xampp"
set "PHP=%XAMPP_DIR%\php\php.exe"
if not exist "%PHP%" (
    echo PHP tidak ditemukan di %PHP%. Atur variabel XAMPP_DIR.
    pause
    exit /b 1
)
if "%POS_HOST%"=="" set "POS_HOST=0.0.0.0"
if "%POS_PORT%"=="" set "POS_PORT=8000"
echo Menjalankan POS di http://%POS_HOST%:%POS_PORT%  (tekan Ctrl+C untuk berhenti)
"%PHP%" artisan serve --host=%POS_HOST% --port=%POS_PORT%
