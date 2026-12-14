@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator (Pure Batch via mshta/vbscript)
net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\elev.vbs"
    echo UAC.ShellExecute "%~f0", "", "%~dp0", "runas", 1 >> "%TEMP%\elev.vbs"
    cscript //nologo "%TEMP%\elev.vbs"
    del /f /q "%TEMP%\elev.vbs" >nul 2>&1
    exit /b
)

:: Enable ANSI escape sequences
for /f %%A in ('echo prompt $E^| cmd') do set "ESC=%%A"
set "C_RST=%ESC%[0m"
set "C_ICE=%ESC%[38;2;0;210;255m"
set "C_FIRE=%ESC%[38;2;255;110;40m"
set "C_OK=%ESC%[38;2;80;230;140m"
set "C_DIM=%ESC%[38;2;140;155;170m"
set "C_ERR=%ESC%[38;2;255;75;75m"

title AVIS & CBORD Installer

set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
set "INI=%ROOT%\install.ini"
set "REG_SRC=%ROOT%\install.reg"

if not exist "%INI%" (
    echo %C_ERR%[ERROR] install.ini not found at: %INI%%C_RST%
    pause
    exit /b 1
)
if not exist "%REG_SRC%" (
    echo %C_ERR%[ERROR] install.reg not found at: %REG_SRC%%C_RST%
    pause
    exit /b 1
)

:: Parse install.ini
for /f "usebackq tokens=1,* delims==" %%A in ("%INI%") do (
    for /f "tokens=* delims= " %%K in ("%%A") do set "K=%%K"
    if not "!K!"=="" if not "!K:~0,1!"=="[" if not "!K:~0,1!"==";" if not "!K:~0,1!"=="#" (
        set "INI_!K!=%%B"
    )
)

set "EXT=%ROOT%\%INI_ExtDir%"
set "ICO=%EXT%\%INI_ExtIcon%"
if not exist "%ICO%" if exist "%ROOT%\%INI_SrcIcon%" copy /y "%ROOT%\%INI_SrcIcon%" "%ICO%" >nul 2>&1

cls
echo.
echo   %C_FIRE%####%C_RST%   %C_ICE%##   ##  ######   ####%C_RST%     %C_DIM%Mercwar Systems%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%##   ##    ##    ##%C_RST%        %C_ICE%AVIS ^& CBORD v%INI_Version%%C_RST%
echo  %C_FIRE%######%C_RST%  %C_ICE% ## ##     ##     ####%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%  ###    ######      ##%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%   #     ######   ####%C_RST%
echo.

if not exist "%EXT%\%INI_AvisDll%" (
    echo   %C_ERR%[ERROR] Missing %EXT%\%INI_AvisDll%%C_RST%
    pause
    exit /b 1
)
if not exist "%EXT%\%INI_CbordDll%" (
    echo   %C_ERR%[ERROR] Missing %EXT%\%INI_CbordDll%%C_RST%
    pause
    exit /b 1
)

:: Prompt for .php file association
set "ASSOC_PHP=0"
echo   %C_ICE%?%C_RST% %INI_PromptText%
choice /C YN /N /M "    Press [Y] for Yes or [N] for No: "
if not errorlevel 2 set "ASSOC_PHP=1"
echo.

:: Step 1: Create DOS shim and register ext\ in Machine PATH
echo   %C_ICE%[1/4]%C_RST% Creating %C_FIRE%cboard.cmd%C_RST% shim and updating system PATH...
(
    echo @echo off
    echo "%SystemRoot%\System32\rundll32.exe" "%EXT%\%INI_CbordDll%",%INI_CbordEntry% %%*
) > "%EXT%\cboard.cmd"

for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path 2^>nul') do set "CUR_PATH=%%B"
echo ";!CUR_PATH!;" | find /i ";%EXT%;" >nul
if errorlevel 1 (
    reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "!CUR_PATH!;%EXT%" >nul 2>&1
)

:: Step 2: Build resolved .reg from install.reg and import
echo   %C_ICE%[2/4]%C_RST% Applying registry entries from %C_FIRE%install.reg%C_RST%...
set "R_ROOT=%ROOT:\=\\%"
set "R_EXT=%EXT:\=\\%"
set "R_SYS=%SystemRoot:\=\\%\\System32"
set "REG_OUT=%TEMP%\mercwar_install.reg"

if exist "%REG_OUT%" del /f /q "%REG_OUT%" >nul 2>&1
for /f "usebackq delims=" %%L in ("%REG_SRC%") do (
    set "LINE=%%L"
    set "LINE=!LINE:{{ROOT}}=%R_ROOT%!"
    set "LINE=!LINE:{{EXT}}=%R_EXT%!"
    set "LINE=!LINE:{{SYS}}=%R_SYS%!"
    >> "%REG_OUT%" echo !LINE!
)

if "%ASSOC_PHP%"=="1" (
    (
        echo.
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php]
        echo @="%INI_AvisPhpProgId%"
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php\DefaultIcon]
        echo @="%R_EXT%\\%INI_AvisDll%,0"
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php\OpenWithProgids]
        echo "%INI_AvisPhpProgId%"=""
        echo [HKEY_CURRENT_USER\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids]
        echo "%INI_AvisPhpProgId%"=""
    ) >> "%REG_OUT%"
)

reg import "%REG_OUT%" >nul 2>&1
del /f /q "%REG_OUT%" >nul 2>&1

:: Step 3: Generate standalone uninstallers
echo   %C_ICE%[3/4]%C_RST% Generating %C_FIRE%%INI_AvisBat%%C_RST% and %C_FIRE%%INI_CbordBat%%C_RST%...
(
    echo @echo off
    echo net session ^>nul 2^>^&1 ^|^| ^(echo Set UAC = CreateObject^("Shell.Application"^)^>"%%TEMP%%\u.vbs"^&echo UAC.ShellExecute "%%~f0","","","runas",1^>^>"%%TEMP%%\u.vbs"^&cscript //nologo "%%TEMP%%\u.vbs"^&del "%%TEMP%%\u.vbs"^&exit /b^)
    echo for %%%%K in ^("HKLM\SOFTWARE\Classes\%INI_AvisProgId%" "HKLM\SOFTWARE\Classes\%INI_AvisPhpProgId%" "HKCU\Software\Classes\%INI_AvisPhpProgId%" "HKLM\SOFTWARE\Mercwar\AVIS" "%INI_AvisKey%"^) do reg delete %%%%K /f ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\Classes\.php\OpenWithProgids" /v "%INI_AvisPhpProgId%" /f ^>nul 2^>^&1
    echo reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids" /v "%INI_AvisPhpProgId%" /f ^>nul 2^>^&1
    echo ie4uinit.exe -show ^>nul 2^>^&1
    echo echo %INI_AvisDisplay% uninstalled. ^& pause
) > "%EXT%\%INI_AvisBat%"

(
    echo @echo off
    echo net session ^>nul 2^>^&1 ^|^| ^(echo Set UAC = CreateObject^("Shell.Application"^)^>"%%TEMP%%\u.vbs"^&echo UAC.ShellExecute "%%~f0","","","runas",1^>^>"%%TEMP%%\u.vbs"^&cscript //nologo "%%TEMP%%\u.vbs"^&del "%%TEMP%%\u.vbs"^&exit /b^)
    echo del /f /q "%%~dp0cboard.cmd" ^>nul 2^>^&1
    echo for %%%%K in ^("HKLM\SOFTWARE\Classes\%INI_CbordProgId%" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\%INI_CbordDll%" "%INI_CbordKey%"^) do reg delete %%%%K /f ^>nul 2^>^&1
    echo ie4uinit.exe -show ^>nul 2^>^&1
    echo echo %INI_CbordDisplay% uninstalled. ^& pause
) > "%EXT%\%INI_CbordBat%"

:: Step 4: Refresh Windows shell icons cleanly (without restarting Explorer)
echo   %C_ICE%[4/4]%C_RST% Refreshing Windows Shell icons...
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%SystemRoot%\System32\shell32.dll",SHChangeNotify 134217728 0 0 0 >nul 2>&1

echo.
if "%ASSOC_PHP%"=="1" (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextPhp%
) else (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextNoPhp%
)
echo.
pause
exit /b 0
