@echo off
rem Deja los datos como recien instalados. Corre esto antes de cada presentacion.
setlocal
cd /d "%~dp0"
if not defined PHP84 set "PHP84=%~dp0..\Herramientas\php84"
"%PHP84%\php.exe" bin\preparar.php
echo.
echo Recarga las ventanas que tengas abiertas.
pause
