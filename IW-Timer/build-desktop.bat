@echo off
setlocal
cd /d "%~dp0"
set "APP_NAME=InvoiceWala"
echo ========================================================
echo Building %APP_NAME% (%APP_NAME%.exe)...
echo ========================================================

call npm run tauri build
if errorlevel 1 (
    echo.
    echo [ERROR] The build failed. See the messages above.
    pause
    exit /b 1
)

set "RELEASE_DIR="
if exist "%~dp0src-tauri\target\release\%APP_NAME%.exe" (
    set "RELEASE_DIR=%~dp0src-tauri\target\release"
) else if exist "%~dp0src-tauri\target\x86_64-pc-windows-msvc\release\%APP_NAME%.exe" (
    set "RELEASE_DIR=%~dp0src-tauri\target\x86_64-pc-windows-msvc\release"
)

if not defined RELEASE_DIR (
    echo.
    echo [ERROR] %APP_NAME%.exe was not created in the release target folder.
    pause
    exit /b 1
)

rem Newest installer of any version, e.g. "InvoiceWala_2.0.0_x64-setup.exe".
set "SETUP_SRC="
for /f "delims=" %%F in ('dir /b /o:d "%RELEASE_DIR%\bundle\nsis\%APP_NAME%_*_x64-setup.exe" 2^>nul') do set "SETUP_SRC=%RELEASE_DIR%\bundle\nsis\%%F"

copy /Y "%RELEASE_DIR%\%APP_NAME%.exe" "%~dp0%APP_NAME%.exe" >nul
if defined SETUP_SRC copy /Y "%SETUP_SRC%" "%~dp0%APP_NAME% Setup.exe" >nul

echo.
echo ========================================================
echo Build Successful!
echo Standalone Portable: %~dp0%APP_NAME%.exe
if defined SETUP_SRC echo Windows Installer Setup: %~dp0%APP_NAME% Setup.exe
echo ========================================================

pause
