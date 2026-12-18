@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title Build AVIS_CHM + Universal Ctags x64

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
set "MOD=avis_chm"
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
set "OBJ_DIR=%ROOT%\obj_chm"
set "CTAGS_DIR=%ROOT%\ctags"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS_CHM.DLL + CTAGS.EXE X64 BUILD SCRIPT (EXT\REDIST ONLY)               %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ----------------------------------------------------------------------------
:: [0/4] INITIALIZE MSVC X64 TOOLCHAIN & REDIST TREE
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/4]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC x64 toolchain not found.
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% MSVC x64 toolchain ready.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: ----------------------------------------------------------------------------
:: [1/4] CHECK / BUILD UNIVERSAL CTAGS (CTAGS.EXE) VIA NMAKE
:: ----------------------------------------------------------------------------
echo %C_BLU%[1/4]%C_RST% %C_WHT%Checking / building Universal Ctags (ctags.exe)...%C_RST%
if not exist "%CTAGS_DIR%\mk_mvc.mak" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing "%CTAGS_DIR%\mk_mvc.mak". Clone universal-ctags into "%CTAGS_DIR%" first.
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)

if not exist "%CTAGS_DIR%\ctags.exe" (
    echo   %C_GRY%Running nmake -f mk_mvc.mak in %CTAGS_DIR%...%C_RST%
    pushd "%CTAGS_DIR%"
    nmake -f mk_mvc.mak >"%OBJ_DIR%\ctags_nmake.log" 2>&1
    if errorlevel 1 (
        popd
        echo   %C_RED%✖ [ERROR]%C_RST% nmake failed building ctags.exe:
        type "%OBJ_DIR%\ctags_nmake.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    popd
)

if not exist "%CTAGS_DIR%\ctags.exe" (
    echo   %C_RED%✖ [ERROR]%C_RST% nmake finished, but "%CTAGS_DIR%\ctags.exe" was not produced.
    if exist "%OBJ_DIR%\ctags_nmake.log" type "%OBJ_DIR%\ctags_nmake.log"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Verified ctags.exe
echo.

:: ----------------------------------------------------------------------------
:: [2/4] COMPILE RESOURCE SCRIPT (AVIS_CHM.RC)
:: ----------------------------------------------------------------------------
set "RES_ARG="
if exist "%ROOT%\%MOD%.rc" (
    echo %C_BLU%[2/4]%C_RST% %C_WHT%Compiling %MOD%.rc...%C_RST%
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
    echo %C_BLU%[2/4]%C_RST% %C_GRY%Skipping %MOD%.rc ^(not found^)...%C_RST%
)
echo.

:: ----------------------------------------------------------------------------
:: [3/4] COMPILE & LINK AVIS_CHM.DLL INTO EXT\REDIST\
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/4]%C_RST% %C_WHT%Compiling avis_chm_gen.c + avis_chm_api.c...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.dll.old" "%EXT_DIR%\%MOD%.dll" "%EXT_DIR%\ctags.exe" >nul 2>&1
del /q "%REDIST_DIR%\dll\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DIR%\dll\%MOD%.dll" (
    move /y "%REDIST_DIR%\dll\%MOD%.dll" "%REDIST_DIR%\dll\%MOD%.dll.old" >nul
)

set "DEF_ARG="
if exist "%ROOT%\%MOD%.def" set "DEF_ARG=/DEF:"%ROOT%\%MOD%.def""

cl.exe /nologo /LD /O2 /W3 /MD /UTF-8 /D_CRT_SECURE_NO_WARNINGS ^
    /I"%ROOT%" ^
    /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_chm_gen.c" ^
    "%ROOT%\avis_chm_api.c" ^
    %RES_ARG% ^
    kernel32.lib user32.lib ^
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
:: [4/4] DEPLOY ALL REDISTS TO EXT\REDIST\ & CLEAN INTERMEDIATES
:: ----------------------------------------------------------------------------
echo %C_BLU%[4/4]%C_RST% %C_WHT%Deploying %MOD% + ctags.exe artifacts to ext\redist\...%C_RST%
del /q "%REDIST_DIR%\dll\%MOD%.exp" "%REDIST_DIR%\dll\%MOD%.lib" "%REDIST_DIR%\lib\%MOD%.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

del /q "%REDIST_DIR%\dll\ctags.exe" >nul 2>&1
copy /y "%CTAGS_DIR%\ctags.exe" "%REDIST_DIR%\dll\ctags.exe" >nul
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed copying ctags.exe to %REDIST_DIR%\dll\
    pause
    exit /b 1
)

for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
if exist "%ROOT%\%MOD%.def" (
    copy /y "%ROOT%\%MOD%.def" "%REDIST_DIR%\def\%MOD%.def" >nul
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built ^& Deployed %MOD% + ctags.exe to ext\redist\                %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\%MOD%.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%CTAGS  :%C_RST% %C_CYN%%REDIST_DIR%\dll\ctags.exe%C_RST%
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
