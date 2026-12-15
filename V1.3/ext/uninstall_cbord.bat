@echo off
setlocal EnableDelayedExpansion
net session >nul 2>&1 || (echo Set UAC = CreateObject("Shell.Application")>"%TEMP%\u.vbs"&echo UAC.ShellExecute "%~f0","","","runas",1>>"%TEMP%\u.vbs"&cscript //nologo "%TEMP%\u.vbs"&del "%TEMP%\u.vbs"&exit /b)
reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f /reg:64 >nul 2>&1
reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v cbord /f /reg:64 >nul 2>&1
reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v cboard /f /reg:64 >nul 2>&1
set "EXT_DIR=%~dp0"
if "%EXT_DIR:~-1%"=="\" set "EXT_DIR=%EXT_DIR:~0,-1%"
del /f /q "%EXT_DIR%\cbord.cmd" "%EXT_DIR%\cboard.cmd" >nul 2>&1
for %%K in ("HKLM\SOFTWARE\Classes\Mercwar.Cbord" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.exe" "HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD") do reg delete %%K /f /reg:64 >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%EXT_DIR%\cbord.dll",API SendMessageTimeoutA(65535, 26, 0, "Environment", 2, 1000, 0) >nul 2>&1
ie4uinit.exe -show >nul 2>&1
echo CBORD uninstalled. & pause
