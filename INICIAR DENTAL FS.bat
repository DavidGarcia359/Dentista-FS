@echo off
title DENTAL FS - Sistema del consultorio
cd /d "%~dp0"
color 1F

echo.
echo  ======================================================
echo       D E N T A L   F S   -   Consultorio
echo  ======================================================
echo.
echo   Iniciando el sistema... espera unos segundos.
echo   (NO cierres esta ventana: aqui vive el sistema)
echo.

REM --- MySQL (se detiene solo al cerrar esta ventana) ---
start /b "" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone >nul 2>&1

REM --- Servidor web en localhost:8111 (se detiene solo al cerrar esta ventana) ---
start /b "" "C:\xampp\php\php.exe" -S localhost:8111 -t public >nul 2>&1

REM --- Esperar a que MySQL este listo (max. 30 seg.) ---
set /a intentos=0
:esperar
"C:\xampp\mysql\bin\mysqladmin.exe" -u root status >nul 2>&1
if %errorlevel%==0 goto listo
set /a intentos+=1
if %intentos% GEQ 30 goto error
timeout /t 1 /nobreak >nul
goto esperar

:listo
REM --- Abrir el navegador con la aplicacion ---
start "" http://localhost:8111

echo  ======================================================
echo.
echo        LISTO: Dental FS esta funcionando.
echo.
echo        * Se abrio en tu navegador: localhost:8111
echo        * Si no se abrio, escribe localhost:8111
echo
echo        PARA CERRAR: cierra esta ventana (o presiona
echo        cualquier tecla). Los servicios se detendran
echo        solos y todo queda cerrado.
echo.
echo  ======================================================
pause >nul

echo.
echo   Deteniendo Dental FS...
"C:\xampp\mysql\bin\mysqladmin.exe" -u root shutdown >nul 2>&1
timeout /t 2 /nobreak >nul
taskkill /f /im php.exe >nul 2>&1
taskkill /f /im mysqld.exe >nul 2>&1
echo.
echo   Listo: todo quedo detenido. Ya puedes cerrar esta ventana.
timeout /t 4 >nul
exit

:error
echo  ======================================================
echo.
echo   NO SE PUDO INICIAR MySQL.
echo   Revisa que XAMPP este instalado en C:\xampp
echo   o llama a soporte tecnico.
echo.
echo  ======================================================
pause >nul
exit
