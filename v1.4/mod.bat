@echo off
if "%~1"=="" exit /b 0
goto %~1

:step_pf_link
if not exist "%ProgramFiles%\%INI_Publisher%" mkdir "%ProgramFiles%\%INI_Publisher%" >nul 2>&1
if exist "%PF_DIR%" rmdir "%PF_DIR%" >nul 2>&1
mklink /D "%PF_DIR%" "%ROOT%" >nul 2>&1
exit /b 0

:step_path
for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path /reg:64 2^>nul') do set "CUR_PATH=%%B"
echo ";!CUR_PATH!;" | find /i ";%EXT%;" >nul
if errorlevel 1 (
    reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "!CUR_PATH!;%EXT%" /reg:64 >nul 2>&1
)
exit /b 0

:step_reg
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f >nul 2>&1

set "R_ROOT=%ROOT:\=\\%"
set "R_EXT=%EXT:\=\\%"
set "R_SYS=%SystemRoot:\=\\%\\System32"
set "REG_OUT=%TEMP%\mercwar_install.reg"
if exist "%REG_OUT%" del /f /q "%REG_OUT%" >nul 2>&1

for /f "usebackq delims=" %%L in ("%REG_SRC%") do (
    set "LINE=%%L"
    set "LINE=!LINE:{{ROOT}}=%R_ROOT%!"
    set "LINE=!LINE:{{R_ROOT}}=%R_ROOT%!"
    set "LINE=!LINE:{{RAW_ROOT}}=%ROOT%!"
    set "LINE=!LINE:{{EXT}}=%R_EXT%!"
    set "LINE=!LINE:{{SYS}}=%R_SYS%!"
    set "LINE=!LINE:{{Publisher}}=%INI_Publisher%!"
    set "LINE=!LINE:{{Version}}=%INI_Version%!"
    set "LINE=!LINE:{{AvisDll}}=%INI_AvisDll%!"
    set "LINE=!LINE:{{CbordDll}}=%INI_CbordDll%!"
    set "LINE=!LINE:{{ExtIcon}}=%INI_ExtIcon%!"
    set "LINE=!LINE:{{AvisEntry}}=%INI_AvisEntry%!"
    set "LINE=!LINE:{{CbordEntry}}=%INI_CbordEntry%!"
    set "LINE=!LINE:{{AvisCmd}}=%INI_AvisCmd%!"
    set "LINE=!LINE:{{CbordCmd}}=%INI_CbordCmd%!"
    set "LINE=!LINE:{{CboardCmd}}=%INI_CboardCmd%!"
    set "LINE=!LINE:{{AvisProgId}}=%INI_AvisProgId%!"
    set "LINE=!LINE:{{AvisDisplay}}=%INI_AvisDisplay%!"
    set "LINE=!LINE:{{AvisPhpProgId}}=%INI_AvisPhpProgId%!"
    set "LINE=!LINE:{{AvisPhpDisplay}}=%INI_AvisPhpDisplay%!"
    set "LINE=!LINE:{{CbordProgId}}=%INI_CbordProgId%!"
    set "LINE=!LINE:{{CbordDisplay}}=%INI_CbordDisplay%!"
    set "LINE=!LINE:{{AvisBat}}=%INI_AvisBat%!"
    set "LINE=!LINE:{{CbordBat}}=%INI_CbordBat%!"
    call :write_reg_line
)

if "%ASSOC_PHP%"=="1" (
    >> "%REG_OUT%" echo.
    >> "%REG_OUT%" echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php]
    >> "%REG_OUT%" echo @="%INI_AvisPhpProgId%"
    >> "%REG_OUT%" echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php\DefaultIcon]
    >> "%REG_OUT%" echo @="%R_EXT%\\%INI_CbordDll%,-101"
)

reg import "%REG_OUT%" /reg:64 >nul 2>&1
set "REG_ERR=%errorlevel%"
del /f /q "%REG_OUT%" >nul 2>&1
exit /b %REG_ERR%

:write_reg_line
setlocal DisableDelayedExpansion
>> "%REG_OUT%" echo(%LINE%
endlocal
exit /b 0

:step_shortcut
if "%INI_ShortcutName%"=="" set "INI_ShortcutName=CVBPHP.lnk"
if "%INI_TargetScript%"=="" set "INI_TargetScript=cvbphp.avis"
if "%INI_ShortcutDesc%"=="" set "INI_ShortcutDesc=AVIS CVBPHP Runtime"

set "SM_PROG=%ProgramData%\Microsoft\Windows\Start Menu\Programs"
set "SM_DEV=%SM_PROG%\Developer Tools"
if not exist "%SM_DEV%" mkdir "%SM_DEV%" >nul 2>&1

set "SM_LNK=%SM_DEV%\%INI_ShortcutName%"
set "SM_TARGET=%ROOT%\%INI_TargetScript%"
set "SM_LAUNCHER=%ROOT%\cvbphp.vbs"
set "SM_MANIFEST=%ROOT%\cvbphp.VisualElementsManifest.xml"
set "SM_DEV_ICO=%SM_DEV%\%INI_ExtIcon%"

if not exist "%SM_TARGET%" (
    echo   %C_DIM%[WARN] %INI_TargetScript% not found in %ROOT%, skipping shortcut.%C_RST%
    exit /b 0
)

:: 1. Copy favi-con.ico into Developer Tools and set icon path
if exist "%EXT%\%INI_ExtIcon%" (
    copy /y "%EXT%\%INI_ExtIcon%" "%SM_DEV_ICO%" >nul 2>&1
    set "SM_ICON=%SM_DEV_ICO%,0"
) else if exist "%ROOT%\%INI_SrcIcon%" (
    copy /y "%ROOT%\%INI_SrcIcon%" "%SM_DEV_ICO%" >nul 2>&1
    set "SM_ICON=%SM_DEV_ICO%,0"
) else (
    set "SM_ICON=%EXT%\%INI_CbordDll%,-101"
)

:: 2. Create silent VBS launcher in %ROOT%
> "%SM_LAUNCHER%" echo Set sh = CreateObject("WScript.Shell")
>> "%SM_LAUNCHER%" echo sh.Run """%SystemRoot%\System32\rundll32.exe"" ""%EXT%\%INI_AvisDll%"",%INI_AvisEntry% ""%SM_TARGET%""", 0, False

:: 3. Create VisualElementsManifest for Windows 11 Start Menu tile icon
> "%SM_MANIFEST%" echo ^<Application xmlns:xsi="http://w3.org"^>
>> "%SM_MANIFEST%" echo   ^<VisualElements BackgroundColor="#14181E" ShowNameOnSquare150x150Logo="on" ForegroundText="light" Square150x150Logo="%INI_ExtDir%\%INI_ExtIcon%" Square70x70Logo="%INI_ExtDir%\%INI_ExtIcon%"/^>
>> "%SM_MANIFEST%" echo ^</Application^>

:: 4. Clean stale shortcuts and create CVBPHP.lnk inside Developer Tools
del /f /q "%SM_PROG%\%INI_ShortcutName%" >nul 2>&1
del /f /q "%SM_PROG%\Productivity\%INI_ShortcutName%" >nul 2>&1
del /f /q "%SM_LNK%" >nul 2>&1

set "VBS_LNK=%TEMP%\mk_cvbphp_lnk.vbs"
> "%VBS_LNK%" echo Set ws = CreateObject("WScript.Shell")
>> "%VBS_LNK%" echo Set sc = ws.CreateShortcut("%SM_LNK%")
>> "%VBS_LNK%" echo sc.TargetPath = "%SM_LAUNCHER%"
>> "%VBS_LNK%" echo sc.WorkingDirectory = "%ROOT%"
>> "%VBS_LNK%" echo sc.IconLocation = "%SM_ICON%"
>> "%VBS_LNK%" echo sc.Description = "%INI_ShortcutDesc%"
>> "%VBS_LNK%" echo sc.Save
cscript //nologo "%VBS_LNK%" >nul 2>&1
del /f /q "%VBS_LNK%" >nul 2>&1
exit /b 0

:step_uninstallers
if exist "%ROOT%\%INI_AvisBat%" copy /y "%ROOT%\%INI_AvisBat%" "%EXT%\%INI_AvisBat%" >nul 2>&1
if exist "%ROOT%\%INI_CbordBat%" copy /y "%ROOT%\%INI_CbordBat%" "%EXT%\%INI_CbordBat%" >nul 2>&1
exit /b 0

:step_broadcast
"%SystemRoot%\System32\rundll32.exe" "%EXT%\%INI_CbordDll%",%INI_CbordEntry% SHChangeNotify(134217728, 0, 0, 0) >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%EXT%\%INI_CbordDll%",%INI_CbordEntry% SendMessageTimeoutA(65535, 26, 0, "Environment", 2, 1000, 0) >nul 2>&1
powershell.exe -NoProfile -Command "Add-Type -TypeDefinition 'using System;using System.Runtime.InteropServices;public class S{[DllImport(\"shell32.dll\")]public static extern void SHChangeNotify(int e,int f,IntPtr a,IntPtr b);}';[S]::SHChangeNotify(0x08000000,0,[IntPtr]::Zero,[IntPtr]::Zero)" >nul 2>&1
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1

:: Assign Category = 15 (0x0f = Developer Tools) in Windows 11 Start Menu
timeout /t 2 /nobreak >nul 2>&1
reg add "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties\W~Mercwar.AVIS.CVBPHP" /f /v Category /t REG_DWORD /d 15 >nul 2>&1
reg add "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties\W~%ROOT%\cvbphp.vbs" /f /v Category /t REG_DWORD /d 15 >nul 2>&1
for /f "delims=" %%K in ('reg query "HKCU\Software\Microsoft\Windows\CurrentVersion\Start\TileProperties" 2^>nul ^| findstr /i "CVBPHP"') do (
    reg add "%%K" /f /v Category /t REG_DWORD /d 15 >nul 2>&1
)
taskkill /f /im StartMenuExperienceHost.exe >nul 2>&1
exit /b 0
