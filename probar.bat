@echo off
rem Corre las 75 pruebas, PHPStan y la revision de estilo PSR-12.
setlocal
cd /d "%~dp0"
if not defined PHP84 set "PHP84=%~dp0..\Herramientas\php84"
echo === Pruebas
"%PHP84%\php.exe" vendor\bin\phpunit --colors=always
echo.
echo === PHPStan, nivel 8
"%PHP84%\php.exe" vendor\bin\phpstan analyse --no-progress --memory-limit=1G
echo === Estilo PSR-12
"%PHP84%\php.exe" vendor\bin\phpcs && echo Sin errores
echo.
pause
