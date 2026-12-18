@echo off
chcp 65001 >nul
setlocal EnableDelayedExpansion

:: ============================================================================
::  AVIS / CVBPHP v1.4 — NATIVE X64 DLL BUILDER (AVIS_BOX)
:: ============================================================================
set "MOD=avis_box"
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%"

:: Resolve C:\Mercwar-AI\CVBPHP\v1.4 dynamically from dll\projects\<mod>\
for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"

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
echo %C_CYAN%║%C_RST%  %C_BOLD%%C_GOLD%AVIS / CVBPHP v1.4%C_RST%  %C_DIM%│%C_RST%  %C_BOLD%X64 DLL BUILDER :: %MOD%.dll%C_RST%                    %C_CYAN%║%C_RST%
echo %C_CYAN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_DIM%Project Root :%C_RST% %ROOT%
echo   %C_DIM%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ============================================================================
::  [1/4] LOCATE MSVC X64 TOOLCHAIN
:: ============================================================================
echo %C_CYAN%[1/4]%C_RST% Initializing MSVC x64 toolchain...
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

:: ============================================================================
::  [2/4] PREPARE REDIST TREE & STAGE THIRD-PARTY / UPSTREAM HEADERS
:: ============================================================================
echo %C_CYAN%[2/4]%C_RST% Preparing ext\redist\ tree and staging dependencies...
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: Stage upstream avis_root.h into redist\header if root hasn't been built yet
if exist "%BASE_DIR%\dll\projects\root\*.h" copy /y "%BASE_DIR%\dll\projects\root\*.h" "%REDIST_DIR%\header\" >nul

:: Stage any project-local third-party or Windows redistributables if present
if exist "%ROOT%\3rdparty\*.h"   copy /y "%ROOT%\3rdparty\*.h"   "%REDIST_DIR%\header\" >nul
if exist "%ROOT%\3rdparty\*.lib" copy /y "%ROOT%\3rdparty\*.lib" "%REDIST_DIR%\lib\"    >nul
if exist "%ROOT%\3rdparty\*.def" copy /y "%ROOT%\3rdparty\*.def" "%REDIST_DIR%\def\"    >nul
if exist "%ROOT%\3rdparty\*.dll" copy /y "%ROOT%\3rdparty\*.dll" "%REDIST_DIR%\dll\"    >nul
echo   %C_GREEN%[OK]%C_RST%    Redist directories and upstream headers verified.

:: ============================================================================
::  [3/4] COMPILE RESOURCES & LINK X64 DLL
:: ============================================================================
echo %C_CYAN%[3/4]%C_RST% Compiling %MOD%.dll (UTF-8 / DAVIS_BOX_EXPORTS)...
set "RC_OBJ="
if exist "%ROOT%\%MOD%.rc" (
    rc.exe /nologo /fo "%ROOT%\%MOD%.res" "%ROOT%\%MOD%.rc"
    if errorlevel 1 (
        echo   %C_RED%[ERROR]%C_RST% rc.exe failed compiling %MOD%.rc.
        pause
        exit /b 1
    )
    set "RC_OBJ=%ROOT%\%MOD%.res"
)

set "LINK_LIBS="
for %%L in ("%REDIST_DIR%\lib\*.lib") do (
    if /i not "%%~nL"=="%MOD%" (
        set "LINK_LIBS=!LINK_LIBS! "%%~fL""
    )
)

cl.exe /nologo /LD /O2 /W3 /UTF-8 /DAVIS_BOX_EXPORTS ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_box_api.c" ^
    "%ROOT%\avis_box_ui.c" ^
    "%ROOT%\avis_box_format.c" ^
    %RC_OBJ% ^
    !LINK_LIBS! ^
    kernel32.lib user32.lib gdi32.lib shell32.lib ^
    /Fe:"%REDIST_DIR%\dll\%MOD%.dll" ^
    /Fo:"%ROOT%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" /DEF:"%ROOT%\%MOD%.def" /IMPLIB:"%REDIST_DIR%\lib\%MOD%.lib"

if errorlevel 1 (
    echo.
    echo   %C_RED%[ERROR]%C_RST% Build failed for %MOD%.dll.
    del /q "%ROOT%\*.obj" "%ROOT%\*.res" "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" 2>nul
    pause
    exit /b 1
)

:: ============================================================================
::  [4/4] DEPLOY HEADERS / DEFS & CLEAN INTERMEDIATES
:: ============================================================================
echo %C_CYAN%[4/4]%C_RST% Deploying artifacts and cleaning build intermediates...
del /q "%ROOT%\*.obj" "%ROOT%\*.res" "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" 2>nul

for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
if exist "%ROOT%\%MOD%.def" (
    copy /y "%ROOT%\%MOD%.def" "%REDIST_DIR%\def\" >nul
)

echo.
echo %C_GREEN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GREEN%║%C_RST%  %C_BOLD%[SUCCESS]%C_RST% %MOD% artifacts deployed to ext\redist\                     %C_GREEN%║%C_RST%
echo %C_GREEN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GREEN%║%C_RST%  %C_DIM%DLL    :%C_RST% %REDIST_DIR%\dll\%MOD%.dll
echo %C_GREEN%║%C_RST%  %C_DIM%LIB    :%C_RST% %REDIST_DIR%\lib\%MOD%.lib
echo %C_GREEN%║%C_RST%  %C_DIM%DEF    :%C_RST% %REDIST_DIR%\def\%MOD%.def
echo %C_GREEN%║%C_RST%  %C_DIM%HEADER :%C_RST% %REDIST_DIR%\header\*.h
echo %C_GREEN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
