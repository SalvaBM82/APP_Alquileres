@echo off
setlocal
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0Activar-calendario.ps1" %*
if errorlevel 1 echo No se pudo instalar la tarea. Revisa el mensaje anterior.
pause
