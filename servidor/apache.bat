@echo off
rem Arranca Apache con PHP 8.4 para Receso (puertos 8080 y 8090)
set "RECESO=%~dp0.."
for %%i in ("%RECESO%") do set "RECESO=%%~fi"
set "RECESO=%RECESO:\=/%"
set "PHP84=%RECESO%/../Herramientas/php84"
set "XAMPP=C:/xampp"
rem PHP necesita encontrar sus propias bibliotecas (libcrypto, libssl, libsodium)
set "PATH=%~dp0..\..\Herramientas\php84;%PATH%"
"C:\xampp\apache\bin\httpd.exe" -f "%RECESO%/servidor/apache.conf" %*
