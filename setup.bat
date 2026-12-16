@echo off
setlocal EnableDelayedExpansion

set "PROJECT_DIR=%~dp0"
if "%PROJECT_DIR:~-1%"=="\" set "PROJECT_DIR=%PROJECT_DIR:~0,-1%"

echo ==================================================
echo   SecureReport v1.0 - Installer Lokal (Windows)
echo ==================================================
echo Folder proyek: "%PROJECT_DIR%"
echo.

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
    echo PHP tidak ditemukan di PATH maupun folder Laragon standar.
    set /p "PHP_BIN=Masukkan path lengkap ke php.exe (contoh: C:\laragon\bin\php\php-8.3\php.exe): "
)

if not exist "%PHP_BIN%" (
    echo [ERROR] File php.exe tidak ditemukan: "%PHP_BIN%"
    echo Pastikan PHP / Laragon sudah terinstal.
    pause
    exit /b 1
)

echo Menggunakan PHP: "%PHP_BIN%"
echo.

cd /d "%PROJECT_DIR%"
"%PHP_BIN%" "%PROJECT_DIR%\scripts\setup_cli.php"
set "EXIT_CODE=%ERRORLEVEL%"

echo.
if not "%EXIT_CODE%"=="0" (
    echo [GAGAL] Setup berhenti dengan kode kesalahan %EXIT_CODE%.
    pause
    exit /b %EXIT_CODE%
)

echo [BERHASIL] Setup selesai.
pause
exit /b 0
