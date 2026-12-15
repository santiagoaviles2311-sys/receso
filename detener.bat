@echo off
rem Apaga el Apache y el WebSocket de Receso. MySQL queda encendido porque
rem otros proyectos pueden estar usandolo.
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"name='php.exe' or name='httpd.exe'\" | Where-Object { $_.CommandLine -match 'Receso[\\/](bin[\\/]ws-server\.php|servidor[\\/]apache\.conf)' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }"
echo Receso esta apagado.
timeout /t 3 >nul 2>&1
