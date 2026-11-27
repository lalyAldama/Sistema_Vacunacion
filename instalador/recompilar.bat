@echo off
REM Script para recompilar el instalador de Sistema de Vacunacion
REM Uso: Double-click en este archivo o ejecutar desde cmd

cls
echo.
echo ===============================================================
echo   RECOMPILANDO INSTALADOR - SISTEMA DE VACUNACION
echo ===============================================================
echo.

REM Ruta a Inno Setup
set INNO_PATH=C:\Program Files (x86)\Inno Setup 5\ISCC.exe
set ISS_FILE=instalador.iss

REM Verificar que Inno Setup esté instalado
if not exist "%INNO_PATH%" (
    echo ERROR: Inno Setup 5 no encontrado en "%INNO_PATH%"
    echo.
    echo Por favor instala Inno Setup 5 desde:
    echo https://jrsoftware.org/isdl.php
    echo.
    pause
    exit /b 1
)

REM Verificar que el archivo .iss exista
if not exist "%ISS_FILE%" (
    echo ERROR: Archivo "%ISS_FILE%" no encontrado
    echo.
    echo Este script debe ejecutarse desde la carpeta instalador
    echo.
    pause
    exit /b 1
)

echo Compilando instalador...
echo.

REM Compilar
"%INNO_PATH%" "%ISS_FILE%"

REM Verificar resultado
if %ERRORLEVEL% EQU 0 (
    echo.
    echo ===============================================================
    echo   ✓ COMPILACION EXITOSA
    echo ===============================================================
    echo.
    echo El nuevo instalador se creó en: ..\dist\
    echo Archivo: Instalador-Sistema-Vacunacion.exe
    echo.
    pause
) else (
    echo.
    echo ===============================================================
    echo   ✗ ERROR DURANTE LA COMPILACION
    echo ===============================================================
    echo.
    echo Revisa los errores arriba
    echo.
    pause
    exit /b 1
)
