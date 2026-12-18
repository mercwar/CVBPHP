@echo off
setlocal enabledelayedexpansion

:: Enable Windows 11 ANSI Escape Colors
for /f %%a in ('echo prompt $E ^| cmd') do set "ESC=%%a"
set "C_RESET=%ESC%[0m"
set "C_BOLD=%ESC%[1m"
set "C_CYAN=%ESC%[96m"
set "C_GREEN=%ESC%[92m"
set "C_YELLOW=%ESC%[93m"
set "C_RED=%ESC%[91m"
set "C_GRAY=%ESC%[90m"

set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
set "REDIST=C:\Mercwar-AI\CVBPHP\v1.4\ext\redist"
set "LLAMA_DIR=%ROOT%\llama.cpp"
set "LLAMA_BUILD=%LLAMA_DIR%\build-x64"

echo.
echo %C_CYAN%%C_BOLD%====================================================================%C_RESET%
echo %C_CYAN%%C_BOLD%  AVIS / CVBPHP v1.4  ^|  FIREGEM.DLL NATIVE X64 BUILDER%C_RESET%
echo %C_CYAN%%C_BOLD%====================================================================%C_RESET%
echo %C_GRAY%  Project Root : %ROOT%%C_RESET%
echo %C_GRAY%  Redist Target: %REDIST%%C_RESET%
echo.

:: ============================================================================
:: 1. Locate & Initialize MSVC x64 Environment
:: ============================================================================
echo %C_YELLOW%[1/5]%C_RESET% Checking MSVC x64 toolchain...
where cl.exe >nul 2>&1
if errorlevel 1 (
    set "VSWHERE=%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe"
    if exist "!VSWHERE!" (
        for /f "usebackq tokens=*" %%i in (`"!VSWHERE!" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath`) do (
            if exist "%%i\VC\Auxiliary\Build\vcvars64.bat" (
                call "%%i\VC\Auxiliary\Build\vcvars64.bat" >nul 2>&1
            )
        )
    )
)

where cl.exe >nul 2>&1
if errorlevel 1 (
    echo %C_RED%[ERROR] cl.exe not found. Install Visual Studio C++ Build Tools.%C_RESET%
    pause
    exit /b 1
)
echo %C_GREEN%      OK%C_RESET% %C_GRAY%(cl.exe x64 ready)%C_RESET%

:: ============================================================================
:: 2. Ensure x64 llama.lib & ggml*.lib Exist (Rebuild x64 if existing is x86)
:: ============================================================================
echo %C_YELLOW%[2/5]%C_RESET% Verifying x64 llama.cpp libraries...

set "NEED_LLAMA_X64=1"
if exist "%LLAMA_BUILD%\src\Release\llama.lib" (
    set "NEED_LLAMA_X64=0"
) else if exist "%LLAMA_BUILD%\src\llama.lib" (
    set "NEED_LLAMA_X64=0"
)

if "!NEED_LLAMA_X64!"=="1" (
    echo %C_YELLOW%      Existing llama.cpp\build is x86 or missing x64 libs.%C_RESET%
    echo %C_YELLOW%      Building static x64 llama.lib + ggml libs in build-x64...%C_RESET%
    cmake -S "%LLAMA_DIR%" -B "%LLAMA_BUILD%" -A x64 ^
      -DBUILD_SHARED_LIBS=OFF ^
      -DLLAMA_BUILD_TESTS=OFF ^
      -DLLAMA_BUILD_EXAMPLES=OFF ^
      -DLLAMA_BUILD_SERVER=OFF ^
      -DLLAMA_CURL=OFF
    if errorlevel 1 (
        echo %C_RED%[ERROR] CMake x64 configure failed for llama.cpp.%C_RESET%
        pause
        exit /b 1
    )
    cmake --build "%LLAMA_BUILD%" --config Release --target llama -j %NUMBER_OF_PROCESSORS%
    if errorlevel 1 (
        echo %C_RED%[ERROR] CMake x64 build failed for llama.cpp.%C_RESET%
        pause
        exit /b 1
    )
)
echo %C_GREEN%      OK%C_RESET% %C_GRAY%(x64 llama.cpp libraries verified)%C_RESET%

:: ============================================================================
:: 3. Map x64 Headers & Libraries
:: ============================================================================
echo %C_YELLOW%[3/5]%C_RESET% Mapping x64 include and library paths...

set "INC_FLAGS=/I"%ROOT%" /I"%LLAMA_DIR%\include" /I"%LLAMA_DIR%\ggml\include""
set "LIB_FLAGS=/LIBPATH:"%ROOT%""
set "LINK_LIBS=user32.lib kernel32.lib advapi32.lib"

for /f "delims=" %%F in ('dir /s /b "%LLAMA_BUILD%\*.lib" 2^>nul') do (
    echo "%%F" | findstr /I "Release" >nul
    if not errorlevel 1 (
        set "LIB_FLAGS=!LIB_FLAGS! /LIBPATH:"%%~dpF.""
        set "LINK_LIBS=%%~nxF !LINK_LIBS!"
    )
)
echo %C_GREEN%      OK%C_RESET% %C_GRAY%(Linked against x64 static libs)%C_RESET%

:: ============================================================================
:: 4. Compile & Link firegem.dll
:: ============================================================================
echo %C_YELLOW%[4/5]%C_RESET% Compiling and linking %C_BOLD%firegem.dll%C_RESET%...
echo %C_GRAY%--------------------------------------------------------------------%C_RESET%

cl.exe /nologo /W4 /wd4201 /O2 /MD /D_CRT_SECURE_NO_WARNINGS ^
  !INC_FLAGS! ^
  /Fo"%ROOT%\\" ^
  "%ROOT%\FG_Storage.c" ^
  "%ROOT%\FG_Config.c" ^
  "%ROOT%\FG_Events.c" ^
  "%ROOT%\FG_Model.c" ^
  "%ROOT%\FG_Infer.c" ^
  "%ROOT%\firegem.c" ^
  /link /DLL /MACHINE:X64 /INCREMENTAL:NO /DEF:"%ROOT%\firegem.def" ^
  !LIB_FLAGS! ^
  !LINK_LIBS! ^
  /OUT:"%ROOT%\firegem.dll" ^
  /IMPLIB:"%ROOT%\firegem.lib"

set "BUILD_ERR=%ERRORLEVEL%"
echo %C_GRAY%--------------------------------------------------------------------%C_RESET%

if not "%BUILD_ERR%"=="0" (
    echo.
    echo %C_RED%%C_BOLD%[FAILED] firegem.dll build failed with exit code %BUILD_ERR%.%C_RESET%
    echo.
    pause
    exit /b %BUILD_ERR%
)
:: ============================================================================
:: 5. Find AVIS PIDs, Kill Locking Processes & Deploy Artifacts
:: ============================================================================
echo %C_YELLOW%[5/5]%C_RESET% Finding running AVIS PIDs and releasing locks...

for /f "tokens=2 delims=," %%P in ('tasklist /FO CSV /NH ^| findstr /I "avis"') do (
    echo %C_GRAY%      Killing AVIS PID %%~P...%C_RESET%
    taskkill /F /PID %%~P /T >nul 2>&1
)

:: Also catch any process holding a loaded module lock on firegem.dll
powershell -NoProfile -Command "Get-Process | Where-Object { try { $_.Modules.ModuleName -contains 'firegem.dll' } catch { $false } } | ForEach-Object { Write-Host ('      Killing PID ' + $_.Id + ' (' + $_.ProcessName + ') holding firegem.dll'); Stop-Process -Id $_.Id -Force }" >nul 2>&1

timeout /t 1 /nobreak >nul

if exist "%REDIST%\dll" (
    copy /Y "%ROOT%\firegem.dll" "%REDIST%\dll\firegem.dll"
    if errorlevel 1 (
        echo %C_RED%[ERROR] Failed to overwrite %REDIST%\dll\firegem.dll%C_RESET%
        pause
        exit /b 1
    )
)
if exist "%REDIST%\header" copy /Y "%ROOT%\firegem.h"   "%REDIST%\header\firegem.h"     >nul
if exist "%REDIST%\def"    copy /Y "%ROOT%\firegem.def" "%REDIST%\def\firegem.def"       >nul
if exist "%REDIST%\lib"    copy /Y "%ROOT%\firegem.lib" "%REDIST%\lib\firegem.lib"       >nul

echo %C_YELLOW%[5/5]%C_RESET% Deploying build artifacts to AVIS Redist...

if exist "%REDIST%\dll" (
    copy /Y "%ROOT%\firegem.dll" "%REDIST%\dll\firegem.dll"
    if errorlevel 1 (
        echo %C_RED%[ERROR] Failed to overwrite %REDIST%\dll\firegem.dll - close any open AVIS window first!%C_RESET%
        pause
        exit /b 1
    )
)
if exist "%REDIST%\header" copy /Y "%ROOT%\firegem.h"   "%REDIST%\header\firegem.h"     >nul
if exist "%REDIST%\def"    copy /Y "%ROOT%\firegem.def" "%REDIST%\def\firegem.def"       >nul
if exist "%REDIST%\lib"    copy /Y "%ROOT%\firegem.lib" "%REDIST%\lib\firegem.lib"       >nul


echo.
echo %C_GREEN%%C_BOLD%[SUCCESS] Built x64 %ROOT%\firegem.dll%C_RESET%
echo %C_GREEN%          Deployed DLL, Header, DEF, and LIB to %REDIST%%C_RESET%
echo.
pause
endlocal
