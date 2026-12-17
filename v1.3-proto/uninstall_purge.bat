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


@echo off
net session >nul 2>&1 || (powershell -NoProfile -Command "Start-Process '%~f0' -Verb RunAs" & exit /b)

echo Removing stale AVIS v1.2 registry keys...

for %%H in (HKCU HKLM) do (
    reg delete "%%H\Software\Classes\avis_auto_file" /f >nul 2>&1
    reg delete "%%H\Software\Classes\php_auto_file" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisPhp" /f >nul 2>&1
    reg delete "%%H\Software\Classes\.avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\.php" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.avis" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.dll" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" /f >nul 2>&1
)

reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1

ie4uinit.exe -show >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%SystemRoot%\System32\shell32.dll",SHChangeNotify 134217728 0 0 0 >nul 2>&1

echo Done! Now re-run your V1.3 install.bat.
@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
net session >nul 2>&1 || (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\u.vbs"
    echo UAC.ShellExecute "%~f0", "", "", "runas", 1 >> "%TEMP%\u.vbs"
    cscript //nologo "%TEMP%\u.vbs"
    del /f /q "%TEMP%\u.vbs" >nul 2>&1
    exit /b
)

echo Uninstalling AVIS and CBORD (Registry + Windows Environment PATH)...

:: 1. Scrub any AVIS / CBORD / CVBPHP / dc2win_bk paths from System and User Environment PATH
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "foreach ($scope in @('Machine', 'User')) {" ^
    "  $cur = [Environment]::GetEnvironmentVariable('Path', $scope);" ^
    "  if ($cur) {" ^
    "    $clean = ($cur -split ';' | Where-Object { $_ -ne '' -and $_ -notmatch '(?i)(AVIS|CBORD|CVBPHP|dc2win_bk)' }) -join ';';" ^
    "    [Environment]::SetEnvironmentVariable('Path', $clean, $scope);" ^
    "  }" ^
    "}" >nul 2>&1

:: 2. Delete CLI shims and System32 copies if present
for %%F in ("%SystemRoot%\System32\avis.dll" "%SystemRoot%\System32\cbord.dll" "%SystemRoot%\System32\cbord.cmd" "%SystemRoot%\System32\cboard.cmd" "%SystemRoot%\System32\favi-con.ico" "%~dp0cbord.cmd" "%~dp0cboard.cmd" "%~dp0ext\cbord.cmd" "%~dp0ext\cboard.cmd") do (
    if exist %%F del /f /q %%F >nul 2>&1
)

:: 3. Purge all AVIS and CBORD registry keys across HKCU and HKLM (64-bit & 32-bit views)
for %%H in (HKCU HKLM) do (
    reg delete "%%H\Software\Classes\Mercwar.Avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Avis.1" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisPhp" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisPhp.1" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Cbord" /f >nul 2>&1
    reg delete "%%H\Software\Classes\avis_auto_file" /f >nul 2>&1
    reg delete "%%H\Software\Classes\php_auto_file" /f >nul 2>&1
    reg delete "%%H\Software\Classes\.avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\.php" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.avis" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.dll" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cbord.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cboard.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Mercwar" /f >nul 2>&1
)

reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f >nul 2>&1

:: 4. Refresh Windows Shell & Environment
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%SystemRoot%\System32\shell32.dll",SHChangeNotify 134217728 0 0 0 >nul 2>&1
where avis
for /f "delims=" %%F in ('where avis 2^>nul') do del /f /q "%%F"
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\avis.exe" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\avis.cmd" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\avis.bat" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.exe" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.cmd" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.bat" /f >nul 2>&1

echo.
echo [DONE] AVIS and CBORD have been completely uninstalled from PATH and the Registry.

@echo off
:: Auto-elevate to Administrator
net session >nul 2>&1 || (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\u.vbs"
    echo UAC.ShellExecute "%~f0", "", "", "runas", 1 >> "%TEMP%\u.vbs"
    cscript //nologo "%TEMP%\u.vbs"
    del /f /q "%TEMP%\u.vbs" >nul 2>&1
    exit /b
)

echo Searching for and deleting all AVIS shims and shortcuts...

:: 1. Delete any avis.cmd / avis.bat / avis.exe found anywhere in PATH
for /f "delims=" %%F in ('where avis 2^>nul') do (
    echo Deleting PATH match: "%%F"
    del /f /q "%%F" >nul 2>&1
)

:: 2. Delete shims in System32, SysWOW64, Windows, and UserProfile
for %%D in ("%SystemRoot%\System32" "%SystemRoot%\SysWOW64" "%SystemRoot%" "%USERPROFILE%") do (
    del /f /q "%%~D\avis.cmd" "%%~D\avis.bat" "%%~D\avis.exe" "%%~D\cbord.cmd" "%%~D\cboard.cmd" >nul 2>&1
)

:: 3. Delete Start Menu and Desktop shortcuts pointing to AVIS
del /f /q "%APPDATA%\Microsoft\Windows\Start Menu\Programs\AVIS*.lnk" >nul 2>&1
del /f /q "%ProgramData%\Microsoft\Windows\Start Menu\Programs\AVIS*.lnk" >nul 2>&1
del /f /q "%USERPROFILE%\Desktop\AVIS*.lnk" >nul 2>&1

:: 4. Delete all App Paths, Command Processor AutoRun, and Class keys
for %%H in (HKCU HKLM) do (
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.exe" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.bat" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\avis.dll" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cbord.dll" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cbord.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Microsoft\Windows\CurrentVersion\App Paths\cboard.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\avis.exe" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\avis.cmd" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Applications\avis.bat" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Avis" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.AvisPhp" /f >nul 2>&1
    reg delete "%%H\Software\Classes\Mercwar.Cbord" /f >nul 2>&1
    reg delete "%%H\Software\Mercwar" /f >nul 2>&1
)

:: 5. Scrub AVIS/CBORD/dc2win_bk from Machine & User PATH
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "foreach ($s in @('Machine','User')) { $p=[Environment]::GetEnvironmentVariable('Path',$s); if($p){ $c=($p -split ';' | Where-Object { $_ -ne '' -and $_ -notmatch '(?i)(AVIS|CBORD|CVBPHP|dc2win_bk)' }) -join ';'; [Environment]::SetEnvironmentVariable('Path',$c,$s) } }" >nul 2>&1

ie4uinit.exe -show >nul 2>&1
echo.
echo [DONE] All AVIS shims, shortcuts, and registry launchers removed.
where avis & doskey /macros & dir /b "%LOCALAPPDATA%\Microsoft\WindowsApps\avis*" 2>nul & reg query "HKCU\Software\Microsoft\Command Processor" /v AutoRun 2>nul & reg query "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun 2>nul
reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f
reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f

pause

exit /b 0


