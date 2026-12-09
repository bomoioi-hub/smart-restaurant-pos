@echo off
REM =========================================================
REM Menyalakan layanan AI lokal di http://127.0.0.1:8001
REM Hanya dapat diakses dari komputer ini. POS tetap berjalan walaupun jendela ini ditutup.
REM =========================================================
setlocal
cd /d "%~dp0..\ai-engine"
if not exist ".venv\Scripts\python.exe" (
    echo Layanan AI belum dipasang. Jalankan scripts\setup-ai.bat terlebih dahulu.
    pause
    exit /b 1
)
echo Menjalankan layanan AI (tekan Ctrl+C untuk berhenti)...
".venv\Scripts\python.exe" run.py
pause
