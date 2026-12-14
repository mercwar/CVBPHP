@echo off
net session >nul 2>&1 || (echo Set UAC = CreateObject("Shell.Application")>"%TEMP%\u.vbs"&echo UAC.ShellExecute "%~f0","","","runas",1>>"%TEMP%\u.vbs"&cscript //nologo "%TEMP%\u.vbs"&del "%TEMP%\u.vbs"&exit /b)
for %%K in ("HKLM\SOFTWARE\Classes\Mercwar.Avis" "HKLM\SOFTWARE\Classes\Mercwar.AvisPhp" "HKCU\Software\Classes\Mercwar.AvisPhp" "HKLM\SOFTWARE\Mercwar\AVIS" "HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS") do reg delete %%K /f >nul 2>&1
reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Classes\.php\OpenWithProgids" /v "Mercwar.AvisPhp" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids" /v "Mercwar.AvisPhp" /f >nul 2>&1
ie4uinit.exe -show >nul 2>&1
echo AVIS uninstalled. & pause
