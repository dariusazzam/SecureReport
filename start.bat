@echo off
setlocal EnableDelayedExpansion

set "PROJECT_DIR=%~dp0"
if "%PROJECT_DIR:~-1%"=="\" set "PROJECT_DIR=%PROJECT_DIR:~0,-1%"

echo ==================================================
echo   SecureReport v1.0 - Menjalankan Server Lokal
echo ==================================================

set "PHP_BIN="
for /f "delims=" %%I in ('where php 2^>nul') do (
    if not defined PHP_BIN set "PHP_BIN=%%I"
)

if not defined PHP_BIN (
    for /d %%D in ("C:\laragon\bin\php\php-*" "D:\laragon\bin\php\php-*") do (
        if exist "%%~D\php.exe" set "PHP_BIN=%%~D\php.exe"
    )
)

if not defined PHP_BIN (
    echo [ERROR] php.exe tidak ditemukan. Jalankan setup.bat atau periksa instalasi Laragon.
    pause
    exit /b 1
)

if not exist "%PROJECT_DIR%\config\app.php" (
    echo [ERROR] File config\app.php belum ada.
    echo Jalankan setup.bat terlebih dahulu untuk melakukan instalasi awal.
    pause
    exit /b 1
)

cd /d "%PROJECT_DIR%"

"%PHP_BIN%" -r "require 'app/config_loader.php'; require 'app/db.php'; try { db_connection(); exit(0); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }"
if not "%ERRORLEVEL%"=="0" (
    echo.
    echo [ERROR] Gagal terhubung ke database MySQL.
    echo Pastikan layanan MySQL di Laragon sudah dijalankan dan konfigurasi config\app.php benar.
    pause
    exit /b 1
)

set "PORT=8000"
:CHECK_PORT
"%PHP_BIN%" -r "$s = @stream_socket_server('tcp://127.0.0.1:' . $argv[1], $en, $es); if ($s) { fclose($s); exit(0); } exit(1);" %PORT%
if not "%ERRORLEVEL%"=="0" (
    echo Port %PORT% sedang digunakan oleh proses lain.
    set /p "PORT=Masukkan nomor port alternatif (misal 8080): "
    goto CHECK_PORT
)

echo.
echo Server berjalan di: http://127.0.0.1:%PORT%
echo Document root     : "%PROJECT_DIR%\public"
echo Tekan Ctrl+C pada jendela ini untuk menghentikan server.
echo.

start "" "http://127.0.0.1:%PORT%/index.php"
"%PHP_BIN%" -S 127.0.0.1:%PORT% -t "%PROJECT_DIR%\public"
exit /b 0
