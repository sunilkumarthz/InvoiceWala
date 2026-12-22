@echo off
cd /d "%~dp0"
set "APP_NAME=InvoiceWala"
if exist "%~dp0src-tauri\target\x86_64-pc-windows-msvc\release\%APP_NAME%.exe" (
    start "" "%~dp0src-tauri\target\x86_64-pc-windows-msvc\release\%APP_NAME%.exe"
) else if exist "%~dp0src-tauri\target\release\%APP_NAME%.exe" (
    start "" "%~dp0src-tauri\target\release\%APP_NAME%.exe"
) else if exist "%~dp0%APP_NAME%.exe" (
    start "" "%~dp0%APP_NAME%.exe"
) else (
    echo %APP_NAME%.exe not found yet.
    echo Run build-desktop.bat or dev-desktop.bat first.
    pause
)
exit
