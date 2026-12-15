@echo off
setlocal EnableDelayedExpansion
net session >nul 2>&1 || (echo Set UAC = CreateObject("Shell.Application")>"%TEMP%\u.vbs"&echo UAC.ShellExecute "%~f0","","","runas",1>>"%TEMP%\u.vbs"&cscript //nologo "%TEMP%\u.vbs"&del "%TEMP%\u.vbs"&exit /b)
reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f /reg:64 >nul 2>&1
reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v avis /f /reg:64 >nul 2>&1
set "EXT_DIR=%~dp0"
if "%EXT_DIR:~-1%"=="\" set "EXT_DIR=%EXT_DIR:~0,-1%"
for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path /reg:64 2^>nul') do set "P=%%B"
if defined P (
    set "P=;;"
    set "P=;%EXT_DIR%;=;"
    set "P=~1,-1"
    reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "" /reg:64 >nul 2>&1
)
for %%K in ("HKLM\SOFTWARE\ClassesMercwar.Avis" "HKLM\SOFTWARE\ClassesMercwar.AvisPhp" "HKCU\Software\ClassesMercwar.AvisPhp" "HKLM\SOFTWARE\Classes.avis" "HKCU\Software\Classes.avis" "HKLM\SOFTWARE\Classes.php" "HKCU\Software\Classes.php" "HKLM\SOFTWARE\Classes\Applications\rundll32.exe" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Pathsavis.dll" "HKLM\SOFTWARE\Mercwar\AVIS" "HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS") do reg delete %%K /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\SystemFileAssociations.php\shell\RunWithAvis" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\SystemFileAssociations.avis\shell\RunWithAvis" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f /reg:64 >nul 2>&1
if exist "C:\ProgramData\Microsoft\Windows\Start Menu\ProgramsCVBPHP.lnk" del /f /q "C:\ProgramData\Microsoft\Windows\Start Menu\ProgramsCVBPHP.lnk" >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%EXT_DIR%cbord.dll",API SendMessageTimeoutA(65535, 26, 0, "Environment", 2, 1000, 0) >nul 2>&1
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1
echo AVIS uninstalled. & pause
