@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title Build Scintilla + Lexilla x64

:: ----------------------------------------------------------------------------
:: ANSI ESCAPE & COLOR PALETTE INITIALIZATION
:: ----------------------------------------------------------------------------
for /f %%E in ('echo prompt $E^| cmd') do set "ESC=%%E"
set "C_RST=%ESC%[0m"
set "C_CYN=%ESC%[96m"
set "C_BLU=%ESC%[94m"
set "C_GRN=%ESC%[92m"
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

for %%I in ("%ROOT%\..\..\..") do set "REPO_ROOT=%%~fI"
set "REDIST=%ROOT%\redist"
set "EXT_DIR=%REPO_ROOT%\ext"
set "EXT_REDIST=%EXT_DIR%\redist"
set "OBJ_DIR=%ROOT%\obj_engines"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  SCINTILLA.DLL + LEXILLA.DLL NATIVE X64 BUILD SCRIPT (EXT\REDIST ONLY)     %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %EXT_REDIST%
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

if not exist "%REDIST%" mkdir "%REDIST%"
if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do (
    if not exist "%EXT_REDIST%\%%S" mkdir "%EXT_REDIST%\%%S" 2>nul
)

:: ----------------------------------------------------------------------------
:: [1/4] REGISTER CUSTOM LEXAVIS.CXX INTO LEXILLA IF PRESENT
:: ----------------------------------------------------------------------------
if exist "%ROOT%\LexAVIS.cxx" (
    echo %C_BLU%[1/4]%C_RST% %C_WHT%Registering LexAVIS.cxx into Lexilla lexer registry...%C_RST%
    copy /y "%ROOT%\LexAVIS.cxx" "%ROOT%\lexilla\lexers\LexAVIS.cxx" >nul
    if exist "%ROOT%\lexilla\scripts\LexillaGen.py" (
        pushd "%ROOT%\lexilla\scripts"
        python LexillaGen.py >nul 2>&1 || pyw LexillaGen.py >nul 2>&1
        popd
    )
    echo   %C_GRN%✔ [OK]%C_RST% LexAVIS.cxx registered.
) else (
    echo %C_BLU%[1/4]%C_RST% %C_GRY%Skipping LexAVIS.cxx ^(not found in root^)...%C_RST%
)
echo.

:: ----------------------------------------------------------------------------
:: [2/4] BUILD SCINTILLA.DLL
:: ----------------------------------------------------------------------------
if exist "%ROOT%\scintilla\win32\scintilla.mak" (
    echo %C_BLU%[2/4]%C_RST% %C_WHT%Building Scintilla.dll via nmake...%C_RST%
    pushd "%ROOT%\scintilla\win32"
    nmake -f scintilla.mak >"%OBJ_DIR%\scintilla.log" 2>&1
    if errorlevel 1 (
        popd
        echo   %C_RED%✖ [ERROR]%C_RST% Scintilla build failed:
        type "%OBJ_DIR%\scintilla.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    popd
    echo   %C_GRN%✔ [OK]%C_RST% Built Scintilla.dll.
) else (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing "%ROOT%\scintilla\win32\scintilla.mak"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo.

:: ----------------------------------------------------------------------------
:: [3/4] BUILD LEXILLA.DLL
:: ----------------------------------------------------------------------------
if exist "%ROOT%\lexilla\src\lexilla.mak" (
    echo %C_BLU%[3/4]%C_RST% %C_WHT%Building Lexilla.dll via nmake...%C_RST%
    pushd "%ROOT%\lexilla\src"
    nmake -f lexilla.mak >"%OBJ_DIR%\lexilla.log" 2>&1
    if errorlevel 1 (
        popd
        echo   %C_RED%✖ [ERROR]%C_RST% Lexilla build failed:
        type "%OBJ_DIR%\lexilla.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    popd
    echo   %C_GRN%✔ [OK]%C_RST% Built Lexilla.dll.
) else (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing "%ROOT%\lexilla\src\lexilla.mak"
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo.

:: ----------------------------------------------------------------------------
:: [4/4] DEPLOY ARTIFACTS STRICTLY TO EXT\REDIST\
:: ----------------------------------------------------------------------------
echo %C_BLU%[4/4]%C_RST% %C_WHT%Deploying Scintilla + Lexilla artifacts to ext\redist\...%C_RST%
rd /s /q "%OBJ_DIR%" >nul 2>&1
del /q "%EXT_DIR%\*.old" "%EXT_REDIST%\dll\*.old" "%EXT_DIR%\Scintilla.dll" "%EXT_DIR%\Lexilla.dll" >nul 2>&1

if exist "%ROOT%\scintilla\bin\Scintilla.dll" (
    copy /y "%ROOT%\scintilla\bin\Scintilla.dll" "%REDIST%\Scintilla.dll" >nul
    del /q "%EXT_REDIST%\dll\Scintilla.dll" >nul 2>&1
    if exist "%EXT_REDIST%\dll\Scintilla.dll" move /y "%EXT_REDIST%\dll\Scintilla.dll" "%EXT_REDIST%\dll\Scintilla.dll.old" >nul
    copy /y "%REDIST%\Scintilla.dll" "%EXT_REDIST%\dll\Scintilla.dll" >nul
)
if exist "%ROOT%\scintilla\bin\Scintilla.lib" (
    copy /y "%ROOT%\scintilla\bin\Scintilla.lib" "%EXT_REDIST%\lib\Scintilla.lib" >nul
)
if exist "%ROOT%\scintilla\include\*.h" (
    copy /y "%ROOT%\scintilla\include\*.h" "%EXT_REDIST%\header\" >nul
)

if exist "%ROOT%\lexilla\bin\Lexilla.dll" (
    copy /y "%ROOT%\lexilla\bin\Lexilla.dll" "%REDIST%\Lexilla.dll" >nul
    del /q "%EXT_REDIST%\dll\Lexilla.dll" >nul 2>&1
    if exist "%EXT_REDIST%\dll\Lexilla.dll" move /y "%EXT_REDIST%\dll\Lexilla.dll" "%EXT_REDIST%\dll\Lexilla.dll.old" >nul
    copy /y "%REDIST%\Lexilla.dll" "%EXT_REDIST%\dll\Lexilla.dll" >nul
)
if exist "%ROOT%\lexilla\bin\Lexilla.lib" (
    copy /y "%ROOT%\lexilla\bin\Lexilla.lib" "%EXT_REDIST%\lib\Lexilla.lib" >nul
)
if exist "%ROOT%\lexilla\include\*.h" (
    copy /y "%ROOT%\lexilla\include\*.h" "%EXT_REDIST%\header\" >nul
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Built ^& Deployed Scintilla  Lexilla to ext\redist\                %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%EXT_REDIST%\dll\Scintilla.dll + Lexilla.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIB    :%C_RST% %C_CYN%%EXT_REDIST%\lib\Scintilla.lib + Lexilla.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%EXT_REDIST%\header\Scintilla.h + Lexilla.h%C_RST%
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
