@echo off
REM =========================================================
REM Mendaftarkan backup harian otomatis di Windows Task Scheduler.
REM Jalankan sekali (klik kanan > Run as administrator bila diminta).
REM Jam bawaan 23:30; ubah dengan: register-backup-task.bat 22:00
REM Untuk menghapus jadwal: schtasks /Delete /TN "SRPOS Backup Harian" /F
REM Catatan: komputer harus menyala dan MySQL (XAMPP) berjalan pada jam tersebut.
REM =========================================================
setlocal
set "JAM=%~1"
if "%JAM%"=="" set "JAM=23:30"
set "SCRIPT=%~dp0backup-now.bat"
schtasks /Create /TN "SRPOS Backup Harian" /TR "\"%SCRIPT%\"" /SC DAILY /ST %JAM% /F
if errorlevel 1 (
    echo Gagal membuat jadwal. Coba jalankan sebagai administrator.
    pause
    exit /b 1
)
echo Jadwal backup harian dibuat pada pukul %JAM%.
echo Hasil setiap backup dicatat di storage\logs\backup.log dan menu Sistem ^> Backup ^& Keamanan.
pause
