@echo off
net session >nul 2>&1 || (echo Bitte per Rechtsklick "Als Administrator ausfuehren" starten. & pause & exit /b 1)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0install.ps1"
pause
