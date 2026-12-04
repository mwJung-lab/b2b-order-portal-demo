@echo off
rem Double-click to start the demo (web :8080 + mock API :8081)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-dev.ps1"
pause
