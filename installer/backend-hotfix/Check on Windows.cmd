@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0apply-windows.ps1"
set "hotfixExit=%ERRORLEVEL%"
echo.
pause
exit /b %hotfixExit%
