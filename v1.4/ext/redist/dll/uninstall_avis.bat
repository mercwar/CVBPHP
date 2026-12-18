@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\elev_avis.vbs"
    echo UAC.ShellExecute "%~f0", "", "%~dp0", "runas", 1 >> "%TEMP%\elev_avis.vbs"
    cscript //nologo "%TEMP%\elev_avis.vbs"
    del /f /q "%TEMP%\elev_avis.vbs" >nul 2>&1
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
if "%INI_CbordDll%"=="" set "INI_CbordDll=cbord.dll"
if "%INI_CbordEntry%"=="" set "INI_CbordEntry=API"
if "%INI_ExtIcon%"=="" set "INI_ExtIcon=favi-con.ico"
if "%INI_AvisCmd%"=="" set "INI_AvisCmd=avis"
if "%INI_CbordCmd%"=="" set "INI_CbordCmd=cbord"
if "%INI_CboardCmd%"=="" set "INI_CboardCmd=cboard"
if "%INI_AvisProgId%"=="" set "INI_AvisProgId=Mercwar.Avis"
if "%INI_AvisPhpProgId%"=="" set "INI_AvisPhpProgId=Mercwar.AvisPhp"
if "%INI_ShortcutName%"=="" set "INI_ShortcutName=CVBPHP.lnk"
if "%INI_AvisKey%"=="" set "INI_AvisKey=HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS"
if "%INI_CbordKey%"=="" set "INI_CbordKey=HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD"

title Uninstall AVIS / CVBPHP
cls
echo.
echo   %C_FIRE%##   ## ##### ####   ####  ##   ##  ###  ####%C_RST%    %C_DIM%%INI_Publisher%%C_RST%
echo   %C_FIRE%### ### ##    ##  ## ##  ## ##   ## ## ## ##  ##%C_RST%   %C_ICE%AVIS ^& CVBPHP v%INI_Version%%C_RST%
echo   %C_FIRE%## # ## ####  ####   ##     ## # ## ##### ####%C_RST%
echo   %C_FIRE%##   ## ##    ##  ## ##  ## ####### ## ## ##  ##%C_RST%
echo   %C_FIRE%##   ## ##### ##  ##  ####   ## ##  ## ## ##  ##%C_RST%
echo.
echo   %C_ICE% ####  ##   ## ####   ####  ##  ## ####%C_RST%
echo   %C_ICE%##  ## ##   ## ##  ## ##  ## ##  ## ##  ##%C_RST%
echo   %C_ICE%##      ## ##  ####   ####   ###### ####%C_RST%
echo   %C_ICE%##  ##   ###   ##  ## ##     ##  ## ##%C_RST%
echo   %C_ICE% ####     #    ####   ##     ##  ## ##%C_RST%
echo.
echo   %C_FIRE%[UNINSTALL]%C_RST% Removing %C_ICE%AVIS / CVBPHP%C_RST%...
echo.

:: 1. Remove AVIS Registry Keys, File Associations & "Open With" Entries
reg delete "HKLM\SOFTWARE\Mercwar\AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\%INI_AvisProgId%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\%INI_AvisPhpProgId%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\SystemFileAssociations\.php\shell\RunWithAvis" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\.php\OpenWithProgids" /v "%INI_AvisPhpProgId%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\.php\OpenWithList\rundll32.exe" /f /reg:64 >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids" /v "%INI_AvisPhpProgId%" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithList" /f >nul 2>&1

:: Restore rundll32.exe default Open With behavior
reg add "HKLM\SOFTWARE\Classes\Applications\rundll32.exe" /f /v "NoOpenWith" /t REG_SZ /d "" /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\Applications\rundll32.exe" /v "FriendlyAppName" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\Applications\rundll32.exe\DefaultIcon" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\Applications\rundll32.exe\SupportedTypes" /v ".php" /f /reg:64 >nul 2>&1

for /f "tokens=2*" %%A in ('reg query "HKLM\SOFTWARE\Classes\.php" /ve /reg:64 2^>nul') do (
    if /i "%%B"=="%INI_AvisPhpProgId%" (
        reg delete "HKLM\SOFTWARE\Classes\.php" /f /reg:64 >nul 2>&1
    )
)

reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v "%INI_AvisCmd%" /f /reg:64 >nul 2>&1
reg delete "%INI_AvisKey%" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1

:: Remove Start Menu TileProperties for CVBPHP
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties\W~Mercwar.AVIS.CVBPHP" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties\W~%ROOT%\cvbphp.vbs" /f >nul 2>&1
for /f "delims=" %%K in ('reg query "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties" 2^>nul ^| findstr /i "CVBPHP"') do (
    reg delete "%%K" /f >nul 2>&1
)

:: 2. Update Command Processor AutoRun (keep CBORD aliases if CBORD is still installed)
reg query "%INI_CbordKey%" /reg:64 >nul 2>&1
if %errorlevel% equ 0 (
    set "AUTORUN_VAL=doskey %INI_CbordCmd%=start """" ""%SystemRoot%\System32\rundll32.exe"" ""%EXT%\%INI_CbordDll%"",%INI_CbordEntry% $* & doskey %INI_CboardCmd%=start """" ""%SystemRoot%\System32\rundll32.exe"" ""%EXT%\%INI_CbordDll%"",%INI_CbordEntry% $*"
    reg add "HKCU\Software\Microsoft\Command Processor" /f /v "AutoRun" /t REG_SZ /d "!AUTORUN_VAL!" >nul 2>&1
) else (
    reg delete "HKCU\Software\Microsoft\Command Processor" /v "AutoRun" /f >nul 2>&1
    call :clean_path
)

:: 3. Remove Developer Tools Shortcut, Copied Icon, VBS Launcher & Program Files Link
set "SM_PROG=%ProgramData%\Microsoft\Windows\Start Menu\Programs"
del /f /q "%SM_PROG%\Developer Tools\%INI_ShortcutName%" >nul 2>&1
del /f /q "%SM_PROG%\Developer Tools\%INI_ExtIcon%" >nul 2>&1
del /f /q "%SM_PROG%\Productivity\%INI_ShortcutName%" >nul 2>&1
del /f /q "%SM_PROG%\%INI_ShortcutName%" >nul 2>&1
del /f /q "%ROOT%\cvbphp.vbs" "%ROOT%\cvbphp.VisualElementsManifest.xml" "%ROOT%\avis_launch.cmd" >nul 2>&1

if exist "%ProgramFiles%\%INI_Publisher%\AVIS" rmdir "%ProgramFiles%\%INI_Publisher%\AVIS" >nul 2>&1
rmdir "%ProgramFiles%\%INI_Publisher%" >nul 2>&1

:: 4. Refresh Shell & Icon Cache safely
powershell.exe -NoProfile -Command "Add-Type -TypeDefinition 'using System;using System.Runtime.InteropServices;public class S{[DllImport(\"shell32.dll\")]public static extern void SHChangeNotify(int e,int f,IntPtr a,IntPtr b);}';[S]::SHChangeNotify(0x08000000,0,[IntPtr]::Zero,[IntPtr]::Zero)" >nul 2>&1
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1
taskkill /f /im StartMenuExperienceHost.exe >nul 2>&1

echo   %C_OK%[DONE]%C_RST% AVIS and CVBPHP have been uninstalled.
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
