@echo off
rem Enciende Receso completo y abre el navegador.
setlocal
cd /d "%~dp0"
if not defined PHP84 set "PHP84=%~dp0..\Herramientas\php84"
if not exist "%PHP84%\php.exe" (
    echo Falta PHP 8.3 o superior. Mira "Instalacion" en README.md
    pause
    exit /b 1
)
if not exist vendor\autoload.php (
    echo Faltan las bibliotecas. Corre primero: composer install
    pause
    exit /b 1
)

echo [1/4] MySQL
"%PHP84%\php.exe" bin\esperar.php 3306 1 || start "Receso - MySQL" /min "C:\xampp\mysql\bin\mysqld.exe" --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
"%PHP84%\php.exe" bin\esperar.php 3306 30 || goto fallo

echo [2/4] Base de datos
"%PHP84%\php.exe" bin\preparar.php si-falta || goto fallo

echo [3/4] Servidor WebSocket
"%PHP84%\php.exe" bin\esperar.php 8081 1 || start "Receso - WebSocket" /min "%PHP84%\php.exe" "%~dp0bin\ws-server.php"
"%PHP84%\php.exe" bin\esperar.php 8081 15 || goto fallo

echo [4/4] Apache
"%PHP84%\php.exe" bin\esperar.php 8080 1 || start "Receso - Apache" /min cmd /c "%~dp0servidor\apache.bat"
"%PHP84%\php.exe" bin\esperar.php 8080 15 || goto fallo

echo.
echo Listo: http://localhost:8080
start "" http://localhost:8080
exit /b 0

:fallo
echo.
echo Algo no encendio. Los detalles estan en servidor\registros\errores.log
pause
exit /b 1
