@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title AVIS_WV2 3-DLL Build (Headless + Head + Master Porter)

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

set "WV2_INC=%REDIST_DIR%\header"
if not exist "%WV2_INC%\WebView2.h" set "WV2_INC=%ROOT%\wv2-sdk\include"

set "WV2_LIB=%REDIST_DIR%\lib\WebView2Loader.dll.lib"
if not exist "%WV2_LIB%" set "WV2_LIB=%ROOT%\wv2-sdk\lib\WebView2Loader.dll.lib"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS_WV2 3-DLL BUILD (HEADLESS + GUI HEAD + MASTER PORT DISPATCHER)       %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ----------------------------------------------------------------------------
:: [0/4] INITIALIZE MSVC X64 TOOLCHAIN & VERIFY WEBVIEW2 SDK
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/4]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC toolchain not found.
    pause
    exit /b 1
)
if not exist "%WV2_INC%\WebView2.h" (
    echo   %C_RED%✖ [ERROR]%C_RST% WebView2.h not found. Run port_wv2_sdk.bat first.
    pause
    exit /b 1
)
if not exist "%WV2_LIB%" (
    echo   %C_RED%✖ [ERROR]%C_RST% WebView2Loader.dll.lib not found. Run port_wv2_sdk.bat first.
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Toolchain ^& WebView2 SDK ready.
echo.

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: Clear locked DLLs safely before linking
del /q "%REDIST_DIR%\dll\avis_wv2*.dll.old" >nul 2>&1
for %%F in (avis_wv2_headless avis_wv2_head avis_wv2) do (
    del /q "%REDIST_DIR%\dll\%%F.dll" >nul 2>&1
    if exist "%REDIST_DIR%\dll\%%F.dll" (
        move /y "%REDIST_DIR%\dll\%%F.dll" "%REDIST_DIR%\dll\%%F.dll.old" >nul
    )
)

set "RES_ARG="
if exist "%ROOT%\avis_wv2.rc" (
    rc.exe /nologo /fo "%OBJ_DIR%\avis_wv2.res" "%ROOT%\avis_wv2.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if not errorlevel 1 set "RES_ARG=%OBJ_DIR%\avis_wv2.res"
)

:: ----------------------------------------------------------------------------
:: [1/4] BUILD AVIS_WV2_HEADLESS.DLL
:: ----------------------------------------------------------------------------
echo %C_BLU%[1/4]%C_RST% %C_WHT%Building avis_wv2_headless.dll (wv2_hl_env + wv2_hl_nav + wv2_hl_bridge)...%C_RST%
set "DEF_HL="
if exist "%ROOT%\avis_wv2_headless.def" set "DEF_HL=/DEF:"%ROOT%\avis_wv2_headless.def""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DCINTERFACE ^
    /I"%ROOT%" /I"%REDIST_DIR%\header" /I"%WV2_INC%" ^
    "%ROOT%\wv2_hl_env.c" ^
    "%ROOT%\wv2_hl_nav.c" ^
    "%ROOT%\wv2_hl_bridge.c" ^
    "%WV2_LIB%" ^
    kernel32.lib user32.lib ole32.lib oleaut32.lib uuid.lib ^
    /Fe:"%REDIST_DIR%\dll\avis_wv2_headless.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_HL% /IMPLIB:"%REDIST_DIR%\lib\avis_wv2_headless.lib" >"%OBJ_DIR%\cl_hl.log" 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed compiling avis_wv2_headless.dll:
    type "%OBJ_DIR%\cl_hl.log"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built avis_wv2_headless.dll

:: ----------------------------------------------------------------------------
:: [2/4] BUILD AVIS_WV2_HEAD.DLL
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/4]%C_RST% %C_WHT%Building avis_wv2_head.dll...%C_RST%
set "DEF_HD="
if exist "%ROOT%\avis_wv2_head.def" set "DEF_HD=/DEF:"%ROOT%\avis_wv2_head.def""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DCINTERFACE ^
    /I"%ROOT%" /I"%REDIST_DIR%\header" /I"%WV2_INC%" ^
    "%ROOT%\avis_wv2_head.c" ^
    "%WV2_LIB%" ^
    kernel32.lib user32.lib ole32.lib oleaut32.lib uuid.lib ^
    /Fe:"%REDIST_DIR%\dll\avis_wv2_head.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_HD% /IMPLIB:"%REDIST_DIR%\lib\avis_wv2_head.lib" >"%OBJ_DIR%\cl_hd.log" 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed compiling avis_wv2_head.dll:
    type "%OBJ_DIR%\cl_hd.log"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built avis_wv2_head.dll

:: ----------------------------------------------------------------------------
:: [3/4] BUILD AVIS_WV2.DLL (MASTER PORT LOADER)
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/4]%C_RST% %C_WHT%Building avis_wv2.dll (Master Port Loader)...%C_RST%
set "DEF_WV2="
if exist "%ROOT%\avis_wv2.def" set "DEF_WV2=/DEF:"%ROOT%\avis_wv2.def""

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 ^
    /I"%ROOT%" /I"%REDIST_DIR%\header" ^
    "%ROOT%\avis_wv2.c" ^
    %RES_ARG% ^
    kernel32.lib ^
    /Fe:"%REDIST_DIR%\dll\avis_wv2.dll" ^
    /Fo:"%OBJ_DIR%\\" ^
    /link /LIBPATH:"%REDIST_DIR%\lib" %DEF_WV2% /IMPLIB:"%REDIST_DIR%\lib\avis_wv2.lib" >"%OBJ_DIR%\cl_wv2.log" 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Failed compiling avis_wv2.dll:
    type "%OBJ_DIR%\cl_wv2.log"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Built avis_wv2.dll
echo.

:: ----------------------------------------------------------------------------
:: [4/4] DEPLOY HEADERS / DEFS & CLEAN INTERMEDIATES
:: ----------------------------------------------------------------------------
echo %C_BLU%[4/4]%C_RST% %C_WHT%Deploying headers/defs and cleaning build intermediates...%C_RST%
del /q "%REDIST_DIR%\dll\avis_wv2*.exp" "%REDIST_DIR%\dll\avis_wv2*.lib" "%REDIST_DIR%\lib\avis_wv2*.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

if not exist "%REDIST_DIR%\dll\WebView2Loader.dll" (
    if exist "%ROOT%\wv2-sdk\lib\WebView2Loader.dll" (
        copy /y "%ROOT%\wv2-sdk\lib\WebView2Loader.dll" "%REDIST_DIR%\dll\WebView2Loader.dll" >nul
    )
)

for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_DIR%\header\" >nul
)
for %%D in ("%ROOT%\*.def") do (
    copy /y "%%~fD" "%REDIST_DIR%\def\" >nul
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built ^& Deployed AVIS_WV2 3-DLL Suite to ext\redist\             %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLLs   :%C_RST% %C_CYN%%REDIST_DIR%\dll\avis_wv2*.dll + WebView2Loader.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIBs   :%C_RST% %C_CYN%%REDIST_DIR%\lib\avis_wv2*.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DEFs   :%C_RST% %C_CYN%%REDIST_DIR%\def\avis_wv2*.def%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\*.h%C_RST%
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
