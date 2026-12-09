@echo off
REM =========================================================
REM Memasang layanan AI lokal (sekali saja).
REM Prasyarat: Python 3.11 atau lebih baru (centang "Add python.exe to PATH" saat instal).
REM Membuat ai-engine\.venv, memasang paket, dan membuat ai-engine\.env berisi kunci acak.
REM Kunci yang sama harus disalin ke AI_ENGINE_KEY di file .env Laravel.
REM =========================================================
setlocal
cd /d "%~dp0..\ai-engine"
where python >nul 2>nul
if errorlevel 1 (
    echo Python tidak ditemukan. Pasang Python 3.11+ dari python.org lalu jalankan lagi.
    pause
    exit /b 1
)
if not exist ".venv\Scripts\python.exe" python -m venv .venv
".venv\Scripts\python.exe" -m pip install --upgrade pip
".venv\Scripts\python.exe" -m pip install -r requirements.txt
if errorlevel 1 (
    echo Gagal memasang paket Python. Periksa koneksi internet lalu ulangi.
    pause
    exit /b 1
)
".venv\Scripts\python.exe" make_key.py
echo.
echo Selesai. Jalankan scripts\start-ai.bat untuk menyalakan layanan AI.
pause
