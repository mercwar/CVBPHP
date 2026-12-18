@echo off
chcp 65001 >nul
setlocal EnableDelayedExpansion

:: ============================================================================
::  AVIS / CVBPHP v1.4 — PHP 8 SDK & RUNTIME IMPORTER (IMPORT_PHP)
:: ============================================================================
set "MOD=avis_php"
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%"

:: Resolve C:\Mercwar-AI\CVBPHP\v1.4 dynamically from dll\projects\<mod>\
for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"
set "LEGACY_BASE=C:\Mercwar-AI\dc2win\dc2win_bk\dc2php"

:: ANSI Color Palette
for /f %%A in ('echo prompt $E ^| cmd') do set "ESC=%%A"
set "C_RST=%ESC%[0m"
set "C_BOLD=%ESC%[1m"
set "C_DIM=%ESC%[90m"
set "C_CYAN=%ESC%[96m"
set "C_GOLD=%ESC%[93m"
set "C_GREEN=%ESC%[92m"
set "C_RED=%ESC%[91m"

echo.
echo %C_CYAN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYAN%║%C_RST%  %C_BOLD%%C_GOLD%AVIS / CVBPHP v1.4%C_RST%  %C_DIM%│%C_RST%  %C_BOLD%PHP 8 SDK ^& RUNTIME IMPORTER :: %MOD%%C_RST%           %C_CYAN%║%C_RST%
echo %C_CYAN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_DIM%Project Root :%C_RST% %ROOT%
echo   %C_DIM%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ============================================================================
::  [1/4] PREPARE REDIST & PROJECT PHP-DEV DIRECTORIES
:: ============================================================================
echo %C_CYAN%[1/4]%C_RST% Preparing ext\redist\ and php-dev\ directory trees...
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)
if not exist "%REDIST_DIR%\header\php" mkdir "%REDIST_DIR%\header\php" 2>nul
if not exist "%ROOT%\php-dev\include"   mkdir "%ROOT%\php-dev\include"   2>nul
if not exist "%ROOT%\php-dev\lib"       mkdir "%ROOT%\php-dev\lib"       2>nul
if not exist "%BASE_DIR%\php-ext"       mkdir "%BASE_DIR%\php-ext"       2>nul
echo   %C_GREEN%[OK]%C_RST%    Directory structure verified.

:: ============================================================================
::  [2/4] RESOLVE PHP-DEV SDK INCLUDE & LIB PATHS
:: ============================================================================
echo %C_CYAN%[2/4]%C_RST% Locating php.h and PHP import libraries...
set "INC_SRC="
set "LIB_SRC="

for %%R in ("%BASE_DIR%\php-dev" "%LEGACY_BASE%\php-dev") do (
    if not defined INC_SRC if exist "%%~fR" (
        for /f "delims=" %%H in ('dir /s /b "%%~fR\php.h" 2^>nul') do (
            if not defined INC_SRC (
                for %%P in ("%%~dpH..") do set "INC_SRC=%%~fP"
            )
        )
    )
    if not defined LIB_SRC if exist "%%~fR" (
        for /f "delims=" %%L in ('dir /s /b "%%~fR\php8*.lib" 2^>nul') do (
            if not defined LIB_SRC (
                set "LIB_SRC=%%~dpL"
                if "!LIB_SRC:~-1!"=="\" set "LIB_SRC=!LIB_SRC:~0,-1!"
            )
        )
    )
)

if not defined INC_SRC (
    echo   %C_RED%[ERROR]%C_RST% Could not find php.h anywhere inside %BASE_DIR%\php-dev or %LEGACY_BASE%\php-dev.
    pause
    exit /b 1
)
echo   %C_GREEN%[OK]%C_RST%    Include Root : %INC_SRC%
if defined LIB_SRC (
    echo   %C_GREEN%[OK]%C_RST%    Lib Root     : %LIB_SRC%
) else (
    echo   %C_GOLD%[WARN]%C_RST%  No php8*.lib found in php-dev; checking ext\redist\lib\...
)

:: ============================================================================
::  [3/4] IMPORT PHP HEADERS & .LIBS INTO EXT\REDIST\ AND PROJECT PHP-DEV\
:: ============================================================================
echo %C_CYAN%[3/4]%C_RST% Importing PHP SDK headers and .lib files into ext\redist\...
xcopy /e /i /y /q "%INC_SRC%\*" "%ROOT%\php-dev\include\" >nul
if errorlevel 1 (
    echo   %C_RED%[ERROR]%C_RST% Failed copying headers to %ROOT%\php-dev\include\.
    pause
    exit /b 1
)
xcopy /e /i /y /q "%INC_SRC%\*" "%REDIST_DIR%\header\php\" >nul
if errorlevel 1 (
    echo   %C_RED%[ERROR]%C_RST% Failed copying headers to %REDIST_DIR%\header\php\.
    pause
    exit /b 1
)

if defined LIB_SRC (
    copy /y "%LIB_SRC%\*.lib" "%ROOT%\php-dev\lib\" >nul
    copy /y "%LIB_SRC%\*.lib" "%REDIST_DIR%\lib\"    >nul
    if errorlevel 1 (
        echo   %C_RED%[ERROR]%C_RST% Failed copying .lib files to %REDIST_DIR%\lib\.
        pause
        exit /b 1
    )
)
echo   %C_GREEN%[OK]%C_RST%    Headers imported to %REDIST_DIR%\header\php\
echo   %C_GREEN%[OK]%C_RST%    Libs imported to    %REDIST_DIR%\lib\

:: ============================================================================
::  [4/4] IMPORT PHP8 RUNTIME DLLS, DEPENDENCIES & PHP.INI INTO EXT\REDIST\
:: ============================================================================
echo %C_CYAN%[4/4]%C_RST% Importing PHP 8 runtime binaries and extensions into ext\redist\dll\...

if exist "%EXT_DIR%\php8*.dll" (
    copy /y "%EXT_DIR%\php8*.dll" "%REDIST_DIR%\dll\" >nul
)
if exist "%EXT_DIR%\icu*.dll" (
    copy /y "%EXT_DIR%\icu*.dll" "%REDIST_DIR%\dll\" >nul
)
for %%D in (
    libssl-3-x64.dll libcrypto-3-x64.dll libsodium.dll libsqlite3.dll
    libssh2.dll nghttp2.dll brotlicommon.dll brotlidec.dll
    glib-2.dll gmodule-2.dll gobject-2.dll libenchant2.dll libpq.dll libsasl.dll
    php_ffi.dll
) do (
    if exist "%EXT_DIR%\%%D" copy /y "%EXT_DIR%\%%D" "%REDIST_DIR%\dll\" >nul
)

if exist "%LEGACY_BASE%\php\php8*.dll" (
    copy /y "%LEGACY_BASE%\php\php8*.dll" "%REDIST_DIR%\dll\" >nul
)
if exist "%EXT_DIR%\php.ini" (
    copy /y "%EXT_DIR%\php.ini" "%REDIST_DIR%\dll\" >nul
    copy /y "%EXT_DIR%\php.ini" "%BASE_DIR%\"       >nul
) else if exist "%LEGACY_BASE%\php\php.ini" (
    copy /y "%LEGACY_BASE%\php\php.ini" "%REDIST_DIR%\dll\" >nul
    copy /y "%LEGACY_BASE%\php\php.ini" "%BASE_DIR%\"       >nul
)

if exist "%EXT_DIR%\ext\*.dll" (
    xcopy /e /i /y /q "%EXT_DIR%\ext\*" "%BASE_DIR%\php-ext\" >nul
    copy /y "%EXT_DIR%\ext\*.dll" "%REDIST_DIR%\dll\" >nul
) else if exist "%LEGACY_BASE%\php\ext\*.dll" (
    xcopy /e /i /y /q "%LEGACY_BASE%\php\ext\*" "%BASE_DIR%\php-ext\" >nul
    copy /y "%LEGACY_BASE%\php\ext\*.dll" "%REDIST_DIR%\dll\" >nul
)

echo.
echo %C_GREEN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GREEN%║%C_RST%  %C_BOLD%[SUCCESS]%C_RST% PHP 8 SDK ^& runtime binaries imported to ext\redist\         %C_GREEN%║%C_RST%
echo %C_GREEN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GREEN%║%C_RST%  %C_DIM%HEADERS :%C_RST% %REDIST_DIR%\header\php\
echo %C_GREEN%║%C_RST%  %C_DIM%LIBS    :%C_RST% %REDIST_DIR%\lib\
echo %C_GREEN%║%C_RST%  %C_DIM%RUNTIME :%C_RST% %REDIST_DIR%\dll\
echo %C_GREEN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
