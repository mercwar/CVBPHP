@echo off
setlocal EnableDelayedExpansion
net session >nul 2>&1 || (echo Set UAC = CreateObject("Shell.Application")>"%TEMP%\u.vbs"&echo UAC.ShellExecute "%~f0","","","runas",1>>"%TEMP%\u.vbs"&cscript //nologo "%TEMP%\u.vbs"&del "%TEMP%\u.vbs"&exit /b)
reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f /reg:64 >nul 2>&1
for %%K in ("HKLM\SOFTWARE\ClassesMercwar.Cbord" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Pathscbord.dll" "HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD") do reg delete %%K /f /reg:64 >nul 2>&1
ie4uinit.exe -show >nul 2>&1
echo CBORD uninstalled. & pause
