@echo off
setlocal enabledelayedexpansion

cd /d "%~dp0"

set "EXT_DIR=%~dp0..\..\ext"
if not exist "%EXT_DIR%" (
    if exist "C:\Mercwar-AI\CVBPHP\v1.3\ext" (
        set "EXT_DIR=C:\Mercwar-AI\CVBPHP\v1.3\ext"
    ) else (
        mkdir "%EXT_DIR%"
    )
)

echo [1/3] Compiling resource script (atdl.rc)...
rc.exe /nologo /fo atdl.res atdl.rc
if errorlevel 1 (
    echo [ERROR] rc.exe failed. Ensure you are running inside an x64 Native Tools Command Prompt.
    exit /b 1
)

echo [2/3] Compiling and linking atdl.dll (x64)...
cl.exe /nologo /O2 /W3 /MD /LD ^
    atdl_core.c ^
    atdl_apartment.c ^
    atdl_process.c ^
    atdl_thread.c ^
    atdl_fiber.c ^
    atdl_timeout.c ^
    atdl.res ^
    /DEF:atdl.def ^
    kernel32.lib user32.lib ole32.lib ^
    /Fe:"%EXT_DIR%\atdl.dll"

if errorlevel 1 (
    echo [ERROR] cl.exe / link failed.
    del /q *.obj *.res *.exp *.lib 2>nul
	pause
    exit /b 1
)

if exist "C:\Mercwar-AI\CVBPHP\v1.3\ext" (
    if /I not "%EXT_DIR%"=="C:\Mercwar-AI\CVBPHP\v1.3\ext" (
        copy /y "%EXT_DIR%\atdl.dll" "C:\Mercwar-AI\CVBPHP\v1.3\ext\atdl.dll" >nul
    )
)

echo [3/3] Cleaning intermediate build files...
del /q *.obj *.res *.exp *.lib 2>nul

echo [OK] Deployed atdl.dll to "%EXT_DIR%\atdl.dll" and C:\Mercwar-AI\CVBPHP\v1.3\ext\atdl.dll
endlocal
pause