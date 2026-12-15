@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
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

set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
set "INI=%ROOT%\install.ini"
set "REG_SRC=%ROOT%\install.reg"
set "MOD=%ROOT%\mod.bat"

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
if not exist "%MOD%" (
    echo %C_ERR%[ERROR] mod.bat not found at: %MOD%%C_RST%
    pause
    exit /b 1
)

:: Parse install.ini into INI_* variables
for /f "usebackq tokens=1,* delims==" %%A in ("%INI%") do (
    for /f "tokens=* delims= " %%K in ("%%A") do set "K=%%K"
    if not "!K!"=="" if not "!K:~0,1!"=="[" if not "!K:~0,1!"==";" if not "!K:~0,1!"=="#" (
        set "V=%%B"
        for /l %%N in (1,1,5) do if "!V:~-1!"==" " set "V=!V:~0,-1!"
        set "INI_!K!=!V!"
    )
)

title %INI_DoneTitle%

set "SYS=%SystemRoot%\System32"
set "EXT=%ROOT%\%INI_ExtDir%"
set "ICO=%EXT%\%INI_ExtIcon%"
set "PF_DIR=%ProgramFiles%\%INI_Publisher%\AVIS"
if exist "%ROOT%\%INI_SrcIcon%" copy /y "%ROOT%\%INI_SrcIcon%" "%ICO%" >nul 2>&1

cls
echo.
echo   %C_FIRE%####%C_RST%   %C_ICE%##   ##  ######   ####%C_RST%     %C_DIM%%INI_Publisher%%C_RST%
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
echo   %INI_PromptText% %C_ICE%?%C_RST% 
echo.
choice /C YN /N /M "      ...  Press [%C_ICE%Y%C_RST%] for Yes or [%C_ICE%N]%C_RST% for No: ..."
echo.
if not errorlevel 2 set "ASSOC_PHP=1"
echo.

:: Step 1: Link Program Files & Update Machine PATH
echo   %C_ICE%[1/5]%C_RST% Linking %C_FIRE%Program Files%C_RST% and updating Machine PATH...
call "%MOD%" step_pf_link
call "%MOD%" step_path

:: Step 2: Expand and import install.reg
echo   %C_ICE%[2/5]%C_RST% Expanding and importing %C_FIRE%install.reg%C_RST%...
call "%MOD%" step_reg
if errorlevel 1 (
    echo   %C_ERR%[ERROR] reg import failed.%C_RST%
    pause
    exit /b 1
)

:: Step 3: Create Start Menu shortcut to cvbphp.avis
echo   %C_ICE%[3/5]%C_RST% Adding %C_FIRE%%INI_AvisDisplay%%C_RST% to Windows Programs Menu...
call "%MOD%" step_shortcut

:: Step 4: Copy separate uninstallers into ext\
echo   %C_ICE%[4/5]%C_RST% Installing %C_FIRE%%INI_AvisBat%%C_RST% and %C_FIRE%%INI_CbordBat%%C_RST%...
call "%MOD%" step_uninstallers

:: Step 5: Broadcast Shell, Icon & Environment changes
echo   %C_ICE%[5/5]%C_RST% Broadcasting shell and icon changes...
call "%MOD%" step_broadcast

echo.
if "%ASSOC_PHP%"=="1" (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextPhp%
) else (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextNoPhp%
)
echo.
pause
exit /b 0
