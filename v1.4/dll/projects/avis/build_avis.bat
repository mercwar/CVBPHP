@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title Build AVIS.DLL x64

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
set "MOD=avis"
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
set "OBJ_DIR=%ROOT%\obj_avis"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS.DLL X64 DOUBLE-CLICK BOOTSTRAP LOADER BUILD SCRIPT (EXT\REDIST ONLY) %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

taskkill /f /im rundll32.exe >nul 2>&1

:: ----------------------------------------------------------------------------
:: [0/3] INITIALIZE MSVC X64 TOOLCHAIN & REDIST TREE
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC x64 toolchain not found.
    pause
    exit /b 1
)

if not exist "%REDIST_DIR%\lib\avis_dll.lib" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %REDIST_DIR%\lib\avis_dll.lib
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% MSVC x64 toolchain ready.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: Auto-stage newest Firegem icon from programs\assets\cvbphp.ico into favi-con.ico
if exist "%BASE_DIR%\programs\assets\cvbphp.ico" (
    copy /y "%BASE_DIR%\programs\assets\cvbphp.ico" "%ROOT%\favi-con.ico" >nul
    echo   %C_GRN%✔ [ICON]%C_RST% Staged programs\assets\cvbphp.ico as favi-con.ico
) else if not exist "%ROOT%\favi-con.ico" (
    if exist "%BASE_DIR%\favi-con.ico" copy /y "%BASE_DIR%\favi-con.ico" "%ROOT%\favi-con.ico" >nul
    if exist "%BASE_DIR%\dll\projects\cbord\favi-con.ico" copy /y "%BASE_DIR%\dll\projects\cbord\favi-con.ico" "%ROOT%\favi-con.ico" >nul
)

:: ----------------------------------------------------------------------------
:: [1/3] COMPILE RESOURCE SCRIPT (AVIS.RC)
:: ----------------------------------------------------------------------------
set "RES_LINK="
if exist "%ROOT%\%MOD%.rc" (
    echo %C_BLU%[1/3]%C_RST% %C_WHT%Compiling %MOD%.rc...%C_RST%
    rc.exe /nologo /I"%ROOT%" /fo "%OBJ_DIR%\%MOD%.res" "%ROOT%\%MOD%.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if errorlevel 1 (
        echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.rc:
        type "%OBJ_DIR%\rc.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    set "RES_LINK="%OBJ_DIR%\%MOD%.res""
    echo   %C_GRN%✔ [OK]%C_RST% Compiled %MOD%.res ^(Icon ID 101^)
) else (
    echo   %C_RED%✖ [WARN]%C_RST% %MOD%.rc not found in %ROOT% — DLL will have no icon!
)
echo.

:: ----------------------------------------------------------------------------
:: [2/3] COMPILE & LINK AVIS.DLL INTO EXT\REDIST\
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Compiling avis_loader.c + avis_entry.c...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.dll.old" "%EXT_DIR%\%MOD%.dll" "%EXT_DIR%\%MOD%.dll.old" "%EXT_DIR%\avis_dll.dll" >nul 2>&1
del /q "%REDIST_DIR%\dll\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\%MOD%.dll" move /y "%REDIST_DIR%\dll\%MOD%.dll" "%REDIST_DIR%\dll\%MOD%.dll.old" >nul

set "DEF_ARG="
if exist "%ROOT%\%MOD%.def" set "DEF_ARG=/DEF:"%ROOT%\%MOD%.def""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_EXPORTS ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_loader.c" ^
    "%ROOT%\avis_entry.c" ^
    "%REDIST_DIR%\lib\avis_dll.lib" kernel32.lib user32.lib shell32.lib propsys.lib ole32.lib ^
    /Fe:"%REDIST_DIR%\dll\%MOD%.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /MACHINE:X64 /LIBPATH:"%REDIST_DIR%\lib" %DEF_ARG% /IMPLIB:"%REDIST_DIR%\lib\%MOD%.lib" %RES_LINK% >"%OBJ_DIR%\cl.log" 2>&1

if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.dll:
    type "%OBJ_DIR%\cl.log"
    del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built %MOD%.dll with embedded icon resource ^& Windows 11 taskbar AppID.
echo.

:: ----------------------------------------------------------------------------
:: [3/3] DEPLOY ARTIFACTS TO EXT\REDIST\ & EXT\ AND CLEAN INTERMEDIATES
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/3]%C_RST% %C_WHT%Deploying %MOD% artifacts to ext\redist\ ^& ext\...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

copy /y "%REDIST_DIR%\dll\%MOD%.dll" "%EXT_DIR%\%MOD%.dll" >nul

for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
if exist "%ROOT%\%MOD%.def" (
    copy /y "%ROOT%\%MOD%.def" "%REDIST_DIR%\def\%MOD%.def" >nul
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built ^& Deployed %MOD% to ext\redist\ ^& ext\                    %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%EXT DLL:%C_RST% %C_CYN%%EXT_DIR%\%MOD%.dll%C_RST%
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
