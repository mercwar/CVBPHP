@echo off
net session >nul 2>&1 || (echo Set UAC = CreateObject("Shell.Application")>"%TEMP%\u.vbs"&echo UAC.ShellExecute "%~f0","","","runas",1>>"%TEMP%\u.vbs"&cscript //nologo "%TEMP%\u.vbs"&del "%TEMP%\u.vbs"&exit /b)
del /f /q "%~dp0cboard.cmd" >nul 2>&1
for %%K in ("HKLM\SOFTWARE\Classes\Mercwar.Cbord" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" "HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD") do reg delete %%K /f >nul 2>&1
ie4uinit.exe -show >nul 2>&1
echo CBORD uninstalled. & pause
