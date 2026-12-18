@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title Build AVIS_PHP DLL x64

:: ----------------------------------------------------------------------------
:: ANSI ESCAPE & COLOR PALETTE INITIALIZATION
:: ----------------------------------------------------------------------------
for /f %%E in ('echo prompt $E^| cmd') do set "ESC=%%E"
set "C_RST=%ESC%[0m"
set "C_CYN=%ESC%[96m"
set "C_BLU=%ESC%[94m"
set "C_GRN=%ESC%[92m"
set "C_YLW=%ESC%[93m"
set "C_RED=%ESC%[91m"
set "C_GRY=%ESC%[90m"
set "C_WHT=%ESC%[97m"

:: ----------------------------------------------------------------------------
:: DIRECTORY & PATH SETUP
:: ----------------------------------------------------------------------------
set "MOD=avis_php"
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%" || (
    echo %C_RED%[ERROR]%C_RST% Cannot switch to "%ROOT%"
    pause
    exit /b 1
)

for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"
set "OBJ_DIR=%ROOT%\obj_php"

set "PHP_INC=%REDIST_DIR%\header\php"
if not exist "%PHP_INC%\main\php.h" set "PHP_INC=%ROOT%\php-dev\include"

set "PHP_LIB=%REDIST_DIR%\lib\php8ts.lib"
if not exist "%PHP_LIB%" set "PHP_LIB=%ROOT%\php-dev\lib\php8ts.lib"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS_PHP.DLL X64 PHP 8 ENGINE BUILD SCRIPT (EXT\REDIST ONLY)             %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

taskkill /f /im rundll32.exe >nul 2>&1

:: ----------------------------------------------------------------------------
:: [0/3] INITIALIZE MSVC X64 TOOLCHAIN & VERIFY DEPENDENCIES
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC x64 toolchain not found.
    pause
    exit /b 1
)

if not exist "%REDIST_DIR%\lib\avis.lib" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %REDIST_DIR%\lib\avis.lib ^(build dll\projects\avis first^).
    pause
    exit /b 1
)

if not exist "%PHP_INC%\main\php.h" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing PHP headers in %PHP_INC%.
    pause
    exit /b 1
)

if not exist "%PHP_LIB%" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %PHP_LIB%.
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% MSVC x64 + PHP 8 SDK + avis.lib ready.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: ----------------------------------------------------------------------------
:: [1/3] COMPILE RESOURCE SCRIPT (AVIS_PHP.RC)
:: ----------------------------------------------------------------------------
set "RES_ARG="
if exist "%ROOT%\%MOD%.rc" (
    echo %C_BLU%[1/3]%C_RST% %C_WHT%Compiling %MOD%.rc...%C_RST%
    rc.exe /nologo /fo "%OBJ_DIR%\%MOD%.res" "%ROOT%\%MOD%.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if errorlevel 1 (
        echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.rc:
        type "%OBJ_DIR%\rc.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    set "RES_ARG=%OBJ_DIR%\%MOD%.res"
    echo   %C_GRN%✔ [OK]%C_RST% Compiled %MOD%.res
) else (
    echo %C_BLU%[1/3]%C_RST% %C_GRY%Skipping %MOD%.rc ^(not found^)...%C_RST%
)
echo.

:: ----------------------------------------------------------------------------
:: [2/3] COMPILE & LINK AVIS_PHP.DLL INTO EXT\REDIST\
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Compiling avis_php_sapi.c + avis_php_entry.c...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.dll.old" "%EXT_DIR%\%MOD%.dll" >nul 2>&1
del /q "%REDIST_DIR%\dll\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\%MOD%.dll" (
    move /y "%REDIST_DIR%\dll\%MOD%.dll" "%REDIST_DIR%\dll\%MOD%.dll.old" >nul
)

set "DEF_ARG="
if exist "%ROOT%\%MOD%.def" set "DEF_ARG=/DEF:"%ROOT%\%MOD%.def""

set "PHP_WIN32_INC="
if exist "%PHP_INC%\win32\zend_config.h" set "PHP_WIN32_INC=/I"%PHP_INC%\win32""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_PHP_EXPORTS ^
    /wd4244 /wd4267 /wd4013 ^
    /D PHP_WIN32 /D ZEND_WIN32 /D ZTS=1 /D ZEND_DEBUG=0 /D _WIN64 ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    /I"%PHP_INC%" ^
    %PHP_WIN32_INC% ^
    /I"%PHP_INC%\main" ^
    /I"%PHP_INC%\Zend" ^
    /I"%PHP_INC%\TSRM" ^
    "%ROOT%\avis_php_zend.c" ^
    "%ROOT%\avis_php_sapi.c" ^
    "%ROOT%\avis_php_entry.c" ^
    %RES_ARG% ^
    "%REDIST_DIR%\lib\avis.lib" "%PHP_LIB%" kernel32.lib user32.lib shell32.lib ole32.lib ^
    /Fe:"%REDIST_DIR%\dll\%MOD%.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /MACHINE:X64 /LIBPATH:"%REDIST_DIR%\lib" %DEF_ARG% /IMPLIB:"%REDIST_DIR%\lib\%MOD%.lib" >"%OBJ_DIR%\cl.log" 2>&1

if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.dll:
    type "%OBJ_DIR%\cl.log"
    del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built %MOD%.dll successfully.
echo.

:: ----------------------------------------------------------------------------
:: [3/3] DEPLOY HEADERS / DEFS TO EXT\REDIST\ & CLEAN INTERMEDIATES
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/3]%C_RST% %C_WHT%Deploying %MOD% artifacts to ext\redist\...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
if exist "%ROOT%\%MOD%.def" (
    copy /y "%ROOT%\%MOD%.def" "%REDIST_DIR%\def\%MOD%.def" >nul
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built ^& Deployed %MOD% to ext\redist\                           %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\%MOD%.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIB    :%C_RST% %C_CYN%%REDIST_DIR%\lib\%MOD%.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DEF    :%C_RST% %C_CYN%%REDIST_DIR%\def\%MOD%.def%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\*.h%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
exit /b 0

:init_msvc
set "VS_PATH="
set "VSWHERE=%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe"
if not exist "%VSWHERE%" exit /b 1
for /f "usebackq tokens=*" %%I in (`"%VSWHERE%" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath`) do (
    set "VS_PATH=%%I"
)
if not defined VS_PATH exit /b 1
if exist "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" (
    call "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" >nul 2>&1
)
exit /b 0
