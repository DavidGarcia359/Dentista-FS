@echo off
REM ============================================================
REM  Dental FS - Inicio de servicios locales (funciona sin internet)
REM  Uso: doble clic. Tambien puede copiarse a la carpeta Inicio
REM  de Windows para que arranque solo al entrar a la sesion.
REM  Arranca: MySQL (con su my.ini) y el servidor web en :8111.
REM ============================================================

cd /d "%~dp0.."
set ROOT=%CD%

echo Iniciando MySQL...
start "MySQL DentalFS" /min "C:\xampp\mysql\bin\mysqld.exe" --defaults-file=C:\xampp\mysql\bin\my.ini --standalone

echo Iniciando servidor web Dental FS (http://localhost:8111)...
start "DentalFS Web" /min "C:\xampp\php\php.exe" -S localhost:8111 -t "%ROOT%\public"

echo.
echo Listo. Abre http://localhost:8111 en el navegador (no requiere internet).
timeout /t 5 >nul
