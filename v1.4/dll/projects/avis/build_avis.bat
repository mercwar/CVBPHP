@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title Build AVIS x64 - ext\redist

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

set "REDIST_DIR="
for %%D in ("%ROOT%\.." "%ROOT%\..\.." "%ROOT%\..\..\.." "%ROOT%\..\..\..\..") do (
    if not defined REDIST_DIR (
        if exist "%%~fD\ext\redist" set "REDIST_DIR=%%~fD\ext\redist"
    )
)
if not defined REDIST_DIR (
    if exist "C:\Mercwar-AI\CVBPHP\v1.4\ext\redist" set "REDIST_DIR=C:\Mercwar-AI\CVBPHP\v1.4\ext\redist"
)
if not defined REDIST_DIR (
    echo %C_RED%[ERROR]%C_RST% Could not locate ext\redist directory!
    pause
    exit /b 1
)

for %%B in ("%REDIST_DIR%\..\..") do set "BASE_DIR=%%~fB"
set "REDIST_DLL=%REDIST_DIR%\dll"
set "REDIST_LIB=%REDIST_DIR%\lib"
set "REDIST_DEF=%REDIST_DIR%\def"
set "REDIST_HDR=%REDIST_DIR%\header"
set "OBJ_DIR=%ROOT%\obj_avis"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  AVIS X64 BUILD ^& DEPLOY - EXT\REDIST\{DLL, LIB, DEF, HEADER}            %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Source Dir :%C_RST% %ROOT%
echo   %C_GRY%Redist Dir :%C_RST% %REDIST_DIR%
echo.

taskkill /f /im rundll32.exe >nul 2>&1

:: ----------------------------------------------------------------------------
:: [0/3] INITIALIZE MSVC X64 TOOLCHAIN & VERIFY FOLDERS
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% MSVC x64 toolchain not found.
    pause
    exit /b 1
)

if not exist "%REDIST_LIB%\avis_dll.lib" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %REDIST_LIB%\avis_dll.lib
    pause
    exit /b 1
)

if not exist "%OBJ_DIR%" mkdir "%OBJ_DIR%"
for %%S in ("%REDIST_DLL%" "%REDIST_LIB%" "%REDIST_DEF%" "%REDIST_HDR%") do (
    if not exist "%%~S" mkdir "%%~S" 2>nul
)
echo   %C_GRN%✔ [OK]%C_RST% Toolchain ^& redist subfolders ready.
echo.

:: Auto-stage icon if available
if exist "%BASE_DIR%\programs\assets\cvbphp.ico" (
    copy /y "%BASE_DIR%\programs\assets\cvbphp.ico" "%ROOT%\favi-con.ico" >nul
) else if not exist "%ROOT%\favi-con.ico" (
    if exist "%BASE_DIR%\favi-con.ico" copy /y "%BASE_DIR%\favi-con.ico" "%ROOT%\favi-con.ico" >nul
    if exist "%BASE_DIR%\dll\projects\cbord\favi-con.ico" copy /y "%BASE_DIR%\dll\projects\cbord\favi-con.ico" "%ROOT%\favi-con.ico" >nul
)

:: ----------------------------------------------------------------------------
:: [1/3] COMPILE RESOURCE SCRIPT (AVIS.RC)
:: ----------------------------------------------------------------------------
set "RES_LINK="
if exist "%ROOT%\%MOD%.rc" (
    where rc.exe >nul 2>&1
    if errorlevel 1 (
        echo   %C_RED%✖ [ERROR]%C_RST% rc.exe not found in PATH.
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    echo %C_BLU%[1/3]%C_RST% %C_WHT%Compiling %MOD%.rc...%C_RST%
    rc.exe /nologo /I"%ROOT%" /fo "%OBJ_DIR%\%MOD%.res" "%ROOT%\%MOD%.rc" >"%OBJ_DIR%\rc.log" 2>&1
    if errorlevel 1 (
        echo   %C_RED%✖ [ERROR]%C_RST% Failed to compile %MOD%.rc:
        type "%OBJ_DIR%\rc.log"
        rd /s /q "%OBJ_DIR%" >nul 2>&1
        pause
        exit /b 1
    )
    set "RES_LINK=%OBJ_DIR%\%MOD%.res"
    echo   %C_GRN%✔ [OK]%C_RST% Compiled %MOD%.res
) else (
    echo   %C_YLW%▲ [WARN]%C_RST% %MOD%.rc not found in %ROOT%
)
echo.

:: ----------------------------------------------------------------------------
:: [2/3] COMPILE & LINK AVIS.DLL -> REDIST\DLL AND AVIS.LIB -> REDIST\LIB
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Compiling %MOD%.dll and %MOD%.lib...%C_RST%

del /q "%REDIST_DLL%\%MOD%.dll.old" >nul 2>&1
del /q "%REDIST_DLL%\%MOD%.dll" >nul 2>&1
if exist "%REDIST_DLL%\%MOD%.dll" move /y "%REDIST_DLL%\%MOD%.dll" "%REDIST_DLL%\%MOD%.dll.old" >nul 2>&1
del /q "%REDIST_LIB%\%MOD%.lib" "%REDIST_LIB%\%MOD%.exp" >nul 2>&1

if not exist "%ROOT%\avis_loader.c" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %ROOT%\avis_loader.c
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
if not exist "%ROOT%\avis_entry.c" (
    echo   %C_RED%✖ [ERROR]%C_RST% Missing %ROOT%\avis_entry.c
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)

set "DEF_FILE="
if exist "%ROOT%\%MOD%.def" (
    set "DEF_FILE=%ROOT%\%MOD%.def"
) else (
    for %%F in ("%ROOT%\*.def") do (
        if not defined DEF_FILE set "DEF_FILE=%%~fF"
    )
)

if defined DEF_FILE (
    if defined RES_LINK (
        cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_EXPORTS ^
            /I"%ROOT%" ^
            /I"%REDIST_HDR%" ^
            "%ROOT%\avis_loader.c" ^
            "%ROOT%\avis_entry.c" ^
            "%REDIST_LIB%\avis_dll.lib" kernel32.lib user32.lib shell32.lib propsys.lib ole32.lib ^
            /Fe:"%REDIST_DLL%\%MOD%.dll" ^
            /Fo:"%OBJ_DIR%\\" ^
            /link /MACHINE:X64 /LIBPATH:"%REDIST_LIB%" /DEF:"%DEF_FILE%" /IMPLIB:"%REDIST_LIB%\%MOD%.lib" "%RES_LINK%" >"%OBJ_DIR%\cl.log" 2>&1
    ) else (
        cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_EXPORTS ^
            /I"%ROOT%" ^
            /I"%REDIST_HDR%" ^
            "%ROOT%\avis_loader.c" ^
            "%ROOT%\avis_entry.c" ^
            "%REDIST_LIB%\avis_dll.lib" kernel32.lib user32.lib shell32.lib propsys.lib ole32.lib ^
            /Fe:"%REDIST_DLL%\%MOD%.dll" ^
            /Fo:"%OBJ_DIR%\\" ^
            /link /MACHINE:X64 /LIBPATH:"%REDIST_LIB%" /DEF:"%DEF_FILE%" /IMPLIB:"%REDIST_LIB%\%MOD%.lib" >"%OBJ_DIR%\cl.log" 2>&1
    )
) else (
    if defined RES_LINK (
        cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_EXPORTS ^
            /I"%ROOT%" ^
            /I"%REDIST_HDR%" ^
            "%ROOT%\avis_loader.c" ^
            "%ROOT%\avis_entry.c" ^
            "%REDIST_LIB%\avis_dll.lib" kernel32.lib user32.lib shell32.lib propsys.lib ole32.lib ^
            /Fe:"%REDIST_DLL%\%MOD%.dll" ^
            /Fo:"%OBJ_DIR%\\" ^
            /link /MACHINE:X64 /LIBPATH:"%REDIST_LIB%" /IMPLIB:"%REDIST_LIB%\%MOD%.lib" "%RES_LINK%" >"%OBJ_DIR%\cl.log" 2>&1
    ) else (
        cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 /DAVIS_EXPORTS ^
            /I"%ROOT%" ^
            /I"%REDIST_HDR%" ^
            "%ROOT%\avis_loader.c" ^
            "%ROOT%\avis_entry.c" ^
            "%REDIST_LIB%\avis_dll.lib" kernel32.lib user32.lib shell32.lib propsys.lib ole32.lib ^
            /Fe:"%REDIST_DLL%\%MOD%.dll" ^
            /Fo:"%OBJ_DIR%\\" ^
            /link /MACHINE:X64 /LIBPATH:"%REDIST_LIB%" /IMPLIB:"%REDIST_LIB%\%MOD%.lib" >"%OBJ_DIR%\cl.log" 2>&1
    )
)

if errorlevel 1 (
    echo   %C_RED%✖ [ERROR]%C_RST% Build failed:
    type "%OBJ_DIR%\cl.log"
    del /q "%REDIST_DLL%\%MOD%.exp" "%REDIST_DLL%\%MOD%.lib" "%REDIST_LIB%\%MOD%.exp" >nul 2>&1
    rd /s /q "%OBJ_DIR%" >nul 2>&1
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Compiled %MOD%.dll into %REDIST_DLL%\
echo.

:: ----------------------------------------------------------------------------
:: [3/3] COPY DEF & HEADER FILES INTO EXT\REDIST\DEF AND EXT\REDIST\HEADER
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/3]%C_RST% %C_WHT%Copying .def and .h files into %REDIST_DEF% and %REDIST_HDR%...%C_RST%
del /q "%REDIST_DLL%\%MOD%.exp" "%REDIST_DLL%\%MOD%.lib" "%REDIST_LIB%\%MOD%.exp" >nul 2>&1
rd /s /q "%OBJ_DIR%" >nul 2>&1

set "HDR_COPIED=0"
for %%H in ("%ROOT%\*.h") do (
    copy /y "%%~fH" "%REDIST_HDR%\%%~nxH" >nul
    if not errorlevel 1 (
        echo   %C_GRN%✔ [HDR]%C_RST% Copied %%~nxH -^> %REDIST_HDR%\%%~nxH
        set /a HDR_COPIED+=1
    )
)
if "%HDR_COPIED%"=="0" (
    echo   %C_YLW%▲ [WARN]%C_RST% No *.h files found in %ROOT%
)

set "DEF_COPIED=0"
for %%D in ("%ROOT%\*.def") do (
    copy /y "%%~fD" "%REDIST_DEF%\%%~nxD" >nul
    if not errorlevel 1 (
        echo   %C_GRN%✔ [DEF]%C_RST% Copied %%~nxD -^> %REDIST_DEF%\%%~nxD
        set /a DEF_COPIED+=1
    )
)
if "%DEF_COPIED%"=="0" (
    echo   %C_YLW%▲ [WARN]%C_RST% No *.def files found in %ROOT%
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Deployed %MOD% into ext\redist\ subfolders:                        %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DLL%\%MOD%.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIB    :%C_RST% %C_CYN%%REDIST_LIB%\%MOD%.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DEF    :%C_RST% %C_CYN%%REDIST_DEF%\*.def%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_HDR%\*.h%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
exit /b 0

:init_msvc
set "VS_PATH="
set "VSWHERE=%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe"
if not exist "%VSWHERE%" exit /b 1
for /f "usebackq delims=" %%I in (^""%VSWHERE%" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath^") do (
set "VS_PATH=%%I"
)
if not defined VS_PATH exit /b 1
if exist "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" (
call "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" >nul 2>&1
exit /b %errorlevel%
)
exit /b 1