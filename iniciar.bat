@echo off
REM Inicia el sistema Dental FS (MariaDB + servidor Laravel)
chcp 65001 >nul

echo [1/2] Verificando MariaDB...

"C:\xampp\mysql\bin\mysqladmin.exe" --user=root ping >nul 2>&1 && set "needstart=0" || set "needstart=1"
if "%needstart%"=="1" (
    echo     MariaDB no estaba activo, iniciandolo...
    start "MariaDB" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
)

set /a intentos=0
:espera
"C:\xampp\mysql\bin\mysqladmin.exe" --user=root ping >nul 2>&1
if not errorlevel 1 goto dbok
set /a intentos+=1
if %intentos% gtr 30 (
    echo     No se pudo conectar a MariaDB. Revisa C:\xampp\mysql\data\*.err
    pause
    exit /b 1
)
timeout /t 1 /nobreak >nul
goto espera
:dbok
echo     MariaDB listo.

echo.
echo [2/2] Dental FS en: http://127.0.0.1:8000
echo Usuarios de ejemplo: admin@dentalfs.test / dentista@dentalfs.test / asistente@dentalfs.test (clave: password)
echo Presiona Ctrl+C para detener.
echo.
"C:\xampp\php\php.exe" artisan serve --host=127.0.0.1 --port=8000