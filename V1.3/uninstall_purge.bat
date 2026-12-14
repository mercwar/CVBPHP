@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
net session >nul 2>&1
if %errorlevel% neq 0 (
    powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs -WorkingDirectory '%~dp0'"
    exit /b
)

echo ========================================================
echo   Purging AVIS (1.0.0, v1.1, v1.2, v1.3) and CBORD
echo ========================================================
echo.

echo [1/4] Removing Installed Apps registry entries...
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "$roots = @( " ^
    "  'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall', " ^
    "  'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall', " ^
    "  'HKLM:\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall' " ^
    "); " ^
    "foreach ($r in $roots) { " ^
    "  if (Test-Path $r) { " ^
    "    Get-ChildItem $r | ForEach-Object { " ^
    "      $dn = (Get-ItemProperty $_.PsPath -ErrorAction SilentlyContinue).DisplayName; " ^
    "      $ps = $_.PSChildName; " ^
    "      if ($dn -like '*AVIS*' -or $dn -like '*CBORD*' -or $dn -like '*CBOARD*' -or $ps -like '*AVIS*' -or $ps -like '*CBORD*' -or $ps -like '*CBOARD*') { " ^
    "        Remove-Item $_.PsPath -Recurse -Force -ErrorAction SilentlyContinue; " ^
    "      } " ^
    "    } " ^
    "  } " ^
    "}"

echo [2/4] Removing ProgIDs, App Paths, and File Associations...
for %%H in (HKCU HKLM) do (
    reg delete "%%H\Software\Classes\AVIS" /f >nul 2>&1
    reg delete "%%H\Software\Classes\AVIS.1" /f >nul 2>&1
    reg delete "%%H\Software\Classes\AVIS.1.0" /f >nul 2>&1
    reg delete "%%H\Software\Classes\AVIS.1.1" /f >nul 2>&1
    reg delete "%%H\Software\Classes\AVIS.1.2" /f >nul 2>&1
    reg delete "%%H\Software\Classes\AVIS.1.3" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisScript" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisPhp" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Cbord" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Cboard" /f >nul 2>&1
    reg delete "%%H\Software\Classes\CBORD" /f >nul 2>&1
    reg delete "%%H\Software\Classes\CBOARD" /f >nul 2>&1
    reg delete "%%H\Software\Classes\avis_auto_file" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\avis.exe" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\cbord.exe" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\cboard.exe" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\rundll32.exe" /f >nul 2>&1
)

for %%K in (
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\avis.dll"
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\avis.exe"
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll"
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.exe"
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cboard.dll"
    "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cboard.exe"
    "HKLM\SOFTWARE\Classes\.avis"
    "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.avis"
    "HKCU\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids"
) do (
    reg delete %%K /f >nul 2>&1
)

for /f "tokens=3" %%A in ('reg query "HKLM\SOFTWARE\Classes\.php" /ve 2^>nul') do (
    if /I "%%A"=="Mercwar.AvisPhp" reg delete "HKLM\SOFTWARE\Classes\.php" /f >nul 2>&1
)

echo [3/4] Cleaning System32 copies, DOS shims, and Machine PATH...
for %%F in (
    "%SystemRoot%\System32\avis.dll"
    "%SystemRoot%\System32\avis.cmd"
    "%SystemRoot%\System32\cbord.dll"
    "%SystemRoot%\System32\cbord.cmd"
    "%SystemRoot%\System32\cboard.dll"
    "%SystemRoot%\System32\cboard.cmd"
) do (
    if exist %%F del /f /q %%F >nul 2>&1
)

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "$key = [Microsoft.Win32.Registry]::LocalMachine.OpenSubKey('SYSTEM\CurrentControlSet\Control\Session Manager\Environment', $true); " ^
    "$cur = $key.GetValue('Path', '', 'DoNotExpandEnvironmentNames'); " ^
    "$new = ($cur -split ';' | Where-Object { $_ -ne '' -and $_ -notmatch '(?i)\\AVIS(\\|$)|\\CVBPHP(\\|$)|\\CBORD(\\|$)|\\CBOARD(\\|$)' }) -join ';'; " ^
    "$key.SetValue('Path', $new, 'ExpandString');" >nul 2>&1

echo [4/4] Refreshing Explorer shell...
ie4uinit.exe -show >nul 2>&1

echo.
echo [DONE] All AVIS (1.0.0 - v1.3) and CBORD / cboard system entries have been purged.
pause
exit /b 0
