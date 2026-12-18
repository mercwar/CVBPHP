@echo off
setlocal
set "HERE=%~dp0"
if "%HERE:~-1%"=="\" set "HERE=%HERE:~0,-1%"
for %%I in ("%HERE%\..\..") do set "BASE_DIR=%%~fI"

set "AVIS_DLL=%BASE_DIR%\ext\redist\dll\avis.dll"
set "TEST_SCRIPT=%HERE%\test_avis_bootstrap.avis"

if not exist "%AVIS_DLL%" (
    echo [ERROR] Missing %AVIS_DLL%
    pause
    exit /b 1
)

%avis% "%TEST_SCRIPT%"
if exist "%BASE_DIR%\ext\dll_boot.log" (
    echo.
    echo --- ext\dll_boot.log ---
    type "%BASE_DIR%\ext\dll_boot.log"
)
echo.
pause
endlocal
