@echo off
chcp 65001 >nul
setlocal EnableDelayedExpansion
title AVIS_MSVCEX DLL Build

:: ============================================================================
::  AVIS / CVBPHP v1.4 — NATIVE X64 WIN32 + PDB DEBUGGER INTERFACE (AVIS_MSVCEX)
:: ============================================================================
set "MOD=avis_msvcex"
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%"

for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"
set "OBJ_DIR=%ROOT%\obj"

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
echo %C_CYAN%║%C_RST%  %C_BOLD%%C_GOLD%AVIS / CVBPHP v1.4%C_RST%  %C_DIM%│%C_RST%  %C_BOLD%X64 WIN32 + PDB DEBUGGER :: %MOD%.dll%C_RST%        %C_CYAN%║%C_RST%
echo %C_CYAN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_DIM%Project Root :%C_RST% %ROOT%
echo   %C_DIM%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ============================================================================
::  [1/3] LOCATE MSVC X64 TOOLCHAIN
:: ============================================================================
echo %C_CYAN%[1/3]%C_RST% Initializing MSVC x64 toolchain...
where cl.exe >nul 2>&1
if errorlevel 1 (
    set "VCVARS="
    set "VSWHERE=%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe"
    if exist "!VSWHERE!" (
        for /f "usebackq tokens=*" %%P in (`"!VSWHERE!" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath`) do (
            if exist "%%P\VC\Auxiliary\Build\vcvars64.bat" set "VCVARS=%%P\VC\Auxiliary\Build\vcvars64.bat"
        )
    )
    if not defined VCVARS (
        for %%D in (
            "%ProgramFiles%\Microsoft Visual Studio\2022\Community\VC\Auxiliary\Build\vcvars64.bat"
            "%ProgramFiles%\Microsoft Visual Studio\2022\Professional\VC\Auxiliary\Build\vcvars64.bat"
            "%ProgramFiles%\Microsoft Visual Studio\2022\Enterprise\VC\Auxiliary\Build\vcvars64.bat"
            "%ProgramFiles%\Microsoft Visual Studio\2022\BuildTools\VC\Auxiliary\Build\vcvars64.bat"
        ) do (
            if exist %%D set "VCVARS=%%~D"
        )
    )
    if defined VCVARS call "!VCVARS!" >nul 2>&1
)

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%[ERROR]%C_RST% Could not find vcvars64.bat / cl.exe for x64 MSVC.
    pause
    exit /b 1
)
echo   %C_GREEN%[OK]%C_RST%    MSVC x64 environment ready.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%" 2>nul
if not exist "%EXT_DIR%" mkdir "%EXT_DIR%" 2>nul
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: ============================================================================
::  [2/3] COMPILE RESOURCES & LINK AVIS_MSVCEX.DLL
:: ============================================================================
echo %C_CYAN%[2/3]%C_RST% Compiling avis_msvcex_session.c + avis_msvcex_events.c + avis_msvcex_log.c...
set "RC_OBJ="
if exist "%ROOT%\%MOD%.rc" (
    rc.exe /nologo /fo "%OBJ_DIR%\%MOD%.res" "%ROOT%\%MOD%.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if errorlevel 1 (
        echo   %C_RED%[ERROR]%C_RST% rc.exe failed compiling %MOD%.rc:
        type "%OBJ_DIR%\rc.log"
        pause
        exit /b 1
    )
    set "RC_OBJ=%OBJ_DIR%\%MOD%.res"
)

del /q "%REDIST_DIR%\dll\%MOD%.dll.old" "%EXT_DIR%\%MOD%.dll.old" >nul 2>&1
del /q "%REDIST_DIR%\dll\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\%MOD%.dll" (
    move /y "%REDIST_DIR%\dll\%MOD%.dll" "%REDIST_DIR%\dll\%MOD%.dll.old" >nul
)

set "DEF_OPT="
if exist "%ROOT%\%MOD%.def" set "DEF_OPT=/DEF:"%ROOT%\%MOD%.def""

cl.exe /nologo /LD /O2 /W3 /MD /UTF-8 /D_CRT_SECURE_NO_WARNINGS ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_msvcex_session.c" ^
    "%ROOT%\avis_msvcex_events.c" ^
    "%ROOT%\avis_msvcex_log.c" ^
    %RC_OBJ% ^
    kernel32.lib user32.lib dbghelp.lib ^
    /Fe:"%REDIST_DIR%\dll\%MOD%.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_OPT% /IMPLIB:"%REDIST_DIR%\lib\%MOD%.lib" >"%OBJ_DIR%\cl.log" 2>&1

if errorlevel 1 (
    echo   %C_RED%[ERROR]%C_RST% Build failed for %MOD%.dll:
    type "%OBJ_DIR%\cl.log"
    del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GREEN%[OK]%C_RST%    Built %MOD%.dll + %MOD%.lib successfully.

:: ============================================================================
::  [3/3] DEPLOY ALL REDISTS (EXT\REDIST + EXT) & CLEAN INTERMEDIATES
:: ============================================================================
echo %C_CYAN%[3/3]%C_RST% Deploying redist artifacts and cleaning intermediates...
del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

del /q "%EXT_DIR%\%MOD%.dll" >nul 2>&1
if exist "%EXT_DIR%\%MOD%.dll" move /y "%EXT_DIR%\%MOD%.dll" "%EXT_DIR%\%MOD%.dll.old" >nul
copy /y "%REDIST_DIR%\dll\%MOD%.dll" "%EXT_DIR%\%MOD%.dll" >nul

if exist "%ROOT%\%MOD%.h" (
    copy /y "%ROOT%\%MOD%.h" "%REDIST_DIR%\header\%MOD%.h" >nul
)
if exist "%ROOT%\%MOD%.def" (
    copy /y "%ROOT%\%MOD%.def" "%REDIST_DIR%\def\%MOD%.def" >nul
)

echo.
echo %C_GREEN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GREEN%║%C_RST%  %C_BOLD%[SUCCESS]%C_RST% %MOD%.dll deployed to ext\redist\ ^& ext\                        %C_GREEN%║%C_RST%
echo %C_GREEN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GREEN%║%C_RST%  %C_DIM%DLL    :%C_RST% %REDIST_DIR%\dll\%MOD%.dll
echo %C_GREEN%║%C_RST%  %C_DIM%LIB    :%C_RST% %REDIST_DIR%\lib\%MOD%.lib
echo %C_GREEN%║%C_RST%  %C_DIM%DEF    :%C_RST% %REDIST_DIR%\def\%MOD%.def
echo %C_GREEN%║%C_RST%  %C_DIM%HEADER :%C_RST% %REDIST_DIR%\header\%MOD%.h
echo %C_GREEN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal