@echo off
setlocal

set "SCRIPT_DIR=%~dp0"
set "V14_DIR=%SCRIPT_DIR%v1.4"
set "INSTALL_SCRIPT=%V14_DIR%\install.bat"

if not exist "%INSTALL_SCRIPT%" (
    echo [ERROR] install.bat not found at "%INSTALL_SCRIPT%"
    pause
    exit /b 1
)

call "%INSTALL_SCRIPT%" %*
set "EXIT_CODE=%ERRORLEVEL%"

if not "%EXIT_CODE%"=="0" (
    echo [ERROR] install.bat failed with exit code %EXIT_CODE%.
    pause
    exit /b %EXIT_CODE%
)

pushd "%V14_DIR%"
if exist "cvbphp.avis" (
    %avis% "%TEST_SCRIPT%" cvbphp.avis
) else (
    echo [ERROR] CVBPHP not found in "%V14_DIR%"
)
popd

pause
endlocal & exit /b %EXIT_CODE%
