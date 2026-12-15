@echo off
rem Da un enlace publico temporal (https) con un tunel de Cloudflare.
rem Ojo: en modo demo cualquiera con el enlace puede entrar con las cuentas de prueba.
setlocal
set "TUNEL=%~dp0..\Herramientas\cloudflared.exe"
if not exist "%TUNEL%" set "TUNEL=cloudflared"
"%TUNEL%" tunnel --url http://localhost:8080
pause
