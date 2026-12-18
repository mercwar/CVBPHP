@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\elev_cbord.vbs"
    echo UAC.ShellExecute "%~f0", "", "%~dp0", "runas", 1 >> "%TEMP%\elev_cbord.vbs"
    cscript //nologo "%TEMP%\elev_cbord.vbs"
    del /f /q "%TEMP%\elev_cbord.vbs" >nul 2>&1
    exit /b
)

for /f %%A in ('echo prompt $E^| cmd') do set "ESC=%%A"
set "C_RST=%ESC%[0m"
set "C_ICE=%ESC%[38;2;0;210;255m"
set "C_FIRE=%ESC%[38;2;255;110;40m"
set "C_OK=%ESC%[38;2;80;230;140m"
set "C_DIM=%ESC%[38;2;140;155;170m"

:: Resolve ROOT and EXT whether launched from ROOT, ROOT\ext, or ROOT\ext\redist\dll
set "HERE=%~dp0"
if "%HERE:~-1%"=="\" set "HERE=%HERE:~0,-1%"
if /i "%HERE:~-15%"=="\ext\redist\dll" (
    set "EXT=%HERE%"
    set "ROOT=%HERE:~0,-15%"
) else if /i "%HERE:~-4%"=="\ext" (
    set "EXT=%HERE%"
    set "ROOT=%HERE:~0,-4%"
) else (
    set "ROOT=%HERE%"
    set "EXT=%HERE%\ext\redist\dll"
)

:: Parse install.ini with safe fallbacks
set "INI=%ROOT%\install.ini"
if exist "%INI%" (
    for /f "usebackq tokens=1,* delims==" %%A in ("%INI%") do (
        for /f "tokens=* delims= " %%K in ("%%A") do set "K=%%K"
        if not "!K!"=="" if not "!K:~0,1!"=="[" if not "!K:~0,1!"==";" if not "!K:~0,1!"=="#" (
            set "V=%%B"
            for /l %%N in (1,1,5) do if "!V:~-1!"==" " set "V=!V:~0,-1!"
            set "INI_!K!=!V!"
        )
    )
)
if "%INI_Publisher%"=="" set "INI_Publisher=Mercwar Systems"
if "%INI_Version%"=="" set "INI_Version=1.4"
if not "%INI_ExtDir%"=="" set "EXT=%ROOT%\%INI_ExtDir%"
if "%INI_AvisDll%"=="" set "INI_AvisDll=avis.dll"
if "%INI_AvisEntry%"=="" set "INI_AvisEntry=Avis_Entry"
if "%INI_AvisCmd%"=="" set "INI_AvisCmd=avis"
if "%INI_CbordCmd%"=="" set "INI_CbordCmd=cbord"
if "%INI_CboardCmd%"=="" set "INI_CboardCmd=cboard"
if "%INI_CbordProgId%"=="" set "INI_CbordProgId=Mercwar.Cbord"
if "%INI_AvisKey%"=="" set "INI_AvisKey=HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS"
if "%INI_CbordKey%"=="" set "INI_CbordKey=HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD"

title Uninstall CBORD
cls
echo.
echo   %C_FIRE%##   ## ##### ####   ####  ##   ##  ###  ####%C_RST%    %C_DIM%%INI_Publisher%%C_RST%
echo   %C_FIRE%### ### ##    ##  ## ##  ## ##   ## ## ## ##  ##%C_RST%   %C_ICE%CBORD v%INI_Version%%C_RST%
echo   %C_FIRE%## # ## ####  ####   ##     ## # ## ##### ####%C_RST%
echo   %C_FIRE%##   ## ##    ##  ## ##  ## ####### ## ## ##  ##%C_RST%
echo   %C_FIRE%##   ## ##### ##  ##  ####   ## ##  ## ## ##  ##%C_RST%
echo.
echo   %C_ICE% ####  ####   ####  ####  ####%C_RST%
echo   %C_ICE%##  ## ##  ## ##  ## ##  ## ##  ##%C_RST%
echo   %C_ICE%##     ####   ##  ## ####   ##  ##%C_RST%
echo   %C_ICE%##  ## ##  ## ##  ## ##  ## ##  ##%C_RST%
echo   %C_ICE% ####  ####   ####  ##  ## ####%C_RST%
echo.
echo   %C_FIRE%[UNINSTALL]%C_RST% Removing %C_ICE%CBORD%C_RST%...
echo.

:: 1. Remove CBORD Registry Keys, Environment Variables & Uninstall Entry
reg delete "HKLM\SOFTWARE\Classes\%INI_CbordProgId%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.exe" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.cmd" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cboard.cmd" /f /reg:64 >nul 2>&1
reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v "%INI_CbordCmd%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v "%INI_CboardCmd%" /f /reg:64 >nul 2>&1
reg delete "%INI_CbordKey%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f >nul 2>&1

:: 2. Update Command Processor AutoRun (keep AVIS alias if AVIS is still installed)
reg query "%INI_AvisKey%" /reg:64 >nul 2>&1
if %errorlevel% equ 0 (
    set "AUTORUN_VAL=doskey %INI_AvisCmd%=""%SystemRoot%\System32\rundll32.exe"" ""%EXT%\%INI_AvisDll%"",%INI_AvisEntry% $*"
    reg add "HKCU\Software\Microsoft\Command Processor" /f /v "AutoRun" /t REG_SZ /d "!AUTORUN_VAL!" >nul 2>&1
) else (
    reg delete "HKCU\Software\Microsoft\Command Processor" /v "AutoRun" /f >nul 2>&1
    call :clean_path
)

:: 3. Refresh Shell & Icon Cache safely
powershell.exe -NoProfile -Command "Add-Type -TypeDefinition 'using System;using System.Runtime.InteropServices;public class S{[DllImport(\"shell32.dll\")]public static extern void SHChangeNotify(int e,int f,IntPtr a,IntPtr b);}';[S]::SHChangeNotify(0x08000000,0,[IntPtr]::Zero,[IntPtr]::Zero)" >nul 2>&1
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1

echo   %C_OK%[DONE]%C_RST% CBORD has been uninstalled.
echo.
pause
if /i "%HERE%"=="%EXT%" (
    start "" /b cmd /c "timeout /t 1 /nobreak >nul & del /f /q "%~f0""
)
exit /b 0

:clean_path
for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path /reg:64 2^>nul') do set "CUR_PATH=%%B"
if defined CUR_PATH (
    set "NEW_PATH=!CUR_PATH:;%EXT%=!"
    set "NEW_PATH=!NEW_PATH:%EXT%;=!"
    if not "!NEW_PATH!"=="!CUR_PATH!" (
        reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "!NEW_PATH!" /reg:64 >nul 2>&1
    )
)
exit /b 0
