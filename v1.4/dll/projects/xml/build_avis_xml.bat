@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title AVIS_XML DLL Build (Mini-XML x64)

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
set "MOD=avis_xml"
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
set "MXML_DIR=%ROOT%\mxml"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS_XML.DLL MINI-XML X64 PARSER ^& SERIALIZER BUILD SCRIPT               %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ----------------------------------------------------------------------------
:: [0/3] INITIALIZE MSVC X64 TOOLCHAIN & VERIFY MXML SOURCE
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Initializing MSVC x64 toolchain and verifying Mini-XML...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC toolchain not found.
    pause
    exit /b 1
)

if not exist "%MXML_DIR%\mxml.h" (
    echo   %C_RED%✖ [ERROR]%C_RST% Mini-XML not found at "%MXML_DIR%\mxml.h".
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% MSVC x64 toolchain and Mini-XML verified.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: ----------------------------------------------------------------------------
:: [1/3] COMPILE RESOURCE SCRIPT (AVIS_XML.RC)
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
:: [2/3] COMPILE & LINK AVIS_XML.DLL INTO EXT\REDIST\
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Compiling avis_xml.c + Mini-XML v4 sources...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.dll.old" >nul 2>&1
del /q "%REDIST_DIR%\dll\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\%MOD%.dll" (
    move /y "%REDIST_DIR%\dll\%MOD%.dll" "%REDIST_DIR%\dll\%MOD%.dll.old" >nul
)

set "DEF_ARG="
if exist "%ROOT%\%MOD%.def" set "DEF_ARG=/DEF:"%ROOT%\%MOD%.def""

set "MXML_INC_VC="
if exist "%MXML_DIR%\vcnet" set "MXML_INC_VC=/I"%MXML_DIR%\vcnet""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    /I"%MXML_DIR%" ^
    %MXML_INC_VC% ^
    "%ROOT%\avis_xml.c" ^
    "%MXML_DIR%\mxml-attr.c" ^
    "%MXML_DIR%\mxml-file.c" ^
    "%MXML_DIR%\mxml-get.c" ^
    "%MXML_DIR%\mxml-index.c" ^
    "%MXML_DIR%\mxml-node.c" ^
    "%MXML_DIR%\mxml-options.c" ^
    "%MXML_DIR%\mxml-private.c" ^
    "%MXML_DIR%\mxml-search.c" ^
    "%MXML_DIR%\mxml-set.c" ^
    %RES_ARG% ^
    kernel32.lib user32.lib ^
    /Fe:"%REDIST_DIR%\dll\%MOD%.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_ARG% /IMPLIB:"%REDIST_DIR%\lib\%MOD%.lib" >"%OBJ_DIR%\cl.log" 2>&1

if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.dll:
    type "%OBJ_DIR%\cl.log"
    del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built %MOD%.dll + %MOD%.lib successfully.
echo.

:: ----------------------------------------------------------------------------
:: [3/3] DEPLOY HEADERS / DEFS & CLEAN INTERMEDIATES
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
echo %C_GRN%║%C_WHT%  [DONE] Built %MOD%.dll + %MOD%.lib ^(Mini-XML x64 Engine^)                  %C_GRN%║%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%├─ DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\%MOD%.dll%C_RST%
echo   %C_GRY%├─ LIB    :%C_RST% %C_CYN%%REDIST_DIR%\lib\%MOD%.lib%C_RST%
echo   %C_GRY%├─ DEF    :%C_RST% %C_CYN%%REDIST_DIR%\def\%MOD%.def%C_RST%
echo   %C_GRY%└─ HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\avis_xml.h%C_RST%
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
