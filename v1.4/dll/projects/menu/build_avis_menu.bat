@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title AVIS_MENU Build (Native Win32 Menu Bar & Popup Engine)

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
set "OBJ_DIR=%ROOT%\obj"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS_MENU BUILD (NATIVE WIN32 MENU BAR, SUBMENUS  POPUP ENGINE)        %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ----------------------------------------------------------------------------
:: [0/3] INITIALIZE MSVC X64 TOOLCHAIN
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC x64 toolchain not found.
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Toolchain ready.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: Clear locked DLL safely before linking
del /q "%REDIST_DIR%\dll\avis_menu.dll.old" >nul 2>&1
del /q "%REDIST_DIR%\dll\avis_menu.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\avis_menu.dll" (
    move /y "%REDIST_DIR%\dll\avis_menu.dll" "%REDIST_DIR%\dll\avis_menu.dll.old" >nul
)

set "RES_ARG="
if exist "%ROOT%\avis_menu.rc" (
    rc.exe /nologo /fo "%OBJ_DIR%\avis_menu.res" "%ROOT%\avis_menu.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if not errorlevel 1 set "RES_ARG=%OBJ_DIR%\avis_menu.res"
)

:: ----------------------------------------------------------------------------
:: [1/3] COMPILE & LINK AVIS_MENU.DLL
:: ----------------------------------------------------------------------------
echo %C_BLU%[1/3]%C_RST% %C_WHT%Building avis_menu.dll (avis_menu.c)...%C_RST%
set "DEF_ARG="
if exist "%ROOT%\avis_menu.def" set "DEF_ARG=/DEF:"%ROOT%\avis_menu.def""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 ^
    /I"%ROOT%" /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_menu.c" ^
    %RES_ARG% ^
    kernel32.lib user32.lib ^
    /Fe:"%REDIST_DIR%\dll\avis_menu.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_ARG% /IMPLIB:"%REDIST_DIR%\lib\avis_menu.lib" >"%OBJ_DIR%\cl_menu.log" 2>&1

if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed compiling avis_menu.dll:
    type "%OBJ_DIR%\cl_menu.log"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built avis_menu.dll
echo.

:: ----------------------------------------------------------------------------
:: [2/3] DEPLOY HEADERS / DEFS / LIBS TO EXT\REDIST
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Deploying headers, defs, and import libs to ext\redist...%C_RST%
for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
for %%D in ("%ROOT%\*.def") do (
    copy /y "%%~fD" "%REDIST_DIR%\def\" >nul
)
echo   %C_GRN%✔ [OK]%C_RST% Copied avis_menu.h and avis_menu.def
echo.

:: ----------------------------------------------------------------------------
:: [3/3] CLEAN BUILD INTERMEDIATES
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/3]%C_RST% %C_WHT%Cleaning build intermediates...%C_RST%
del /q "%REDIST_DIR%\dll\avis_menu.exp" "%REDIST_DIR%\dll\avis_menu.lib" "%REDIST_DIR%\lib\avis_menu.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1
echo   %C_GRN%✔ [OK]%C_RST% Cleaned obj\ and linker exports.
echo.

echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built  Deployed AVIS_MENU to ext\redist\                         %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\avis_menu.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIB    :%C_RST% %C_CYN%%REDIST_DIR%\lib\avis_menu.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DEF    :%C_RST% %C_CYN%%REDIST_DIR%\def\avis_menu.def%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\avis_menu.h%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
exit /b 0

:: ----------------------------------------------------------------------------
:: SUBROUTINE: MSVC ENVIRONMENT LOADER
:: ----------------------------------------------------------------------------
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
