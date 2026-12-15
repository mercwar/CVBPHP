@echo off
setlocal EnableDelayedExpansion

:: Auto-elevate to Administrator
net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Set UAC = CreateObject^("Shell.Application"^) > "%TEMP%\elev.vbs"
    echo UAC.ShellExecute "%~f0", "", "%~dp0", "runas", 1 >> "%TEMP%\elev.vbs"
    cscript //nologo "%TEMP%\elev.vbs"
    del /f /q "%TEMP%\elev.vbs" >nul 2>&1
    exit /b
)

:: Enable ANSI escape sequences
for /f %%A in ('echo prompt $E^| cmd') do set "ESC=%%A"
set "C_RST=%ESC%[0m"
set "C_ICE=%ESC%[38;2;0;210;255m"
set "C_FIRE=%ESC%[38;2;255;110;40m"
set "C_OK=%ESC%[38;2;80;230;140m"
set "C_DIM=%ESC%[38;2;140;155;170m"
set "C_ERR=%ESC%[38;2;255;75;75m"

set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
set "INI=%ROOT%\install.ini"
set "REG_SRC=%ROOT%\install.reg"

if not exist "%INI%" (
    echo %C_ERR%[ERROR] install.ini not found at: %INI%%C_RST%
    pause
    exit /b 1
)
if not exist "%REG_SRC%" (
    echo %C_ERR%[ERROR] install.reg not found at: %REG_SRC%%C_RST%
    pause
    exit /b 1
)

:: Parse install.ini into INI_* variables
for /f "usebackq tokens=1,* delims==" %%A in ("%INI%") do (
    for /f "tokens=* delims= " %%K in ("%%A") do set "K=%%K"
    if not "!K!"=="" if not "!K:~0,1!"=="[" if not "!K:~0,1!"==";" if not "!K:~0,1!"=="#" (
        set "INI_!K!=%%B"
    )
)

title %INI_DoneTitle%

set "EXT=%ROOT%\%INI_ExtDir%"
set "ICO=%EXT%\%INI_ExtIcon%"
if not exist "%ICO%" if exist "%ROOT%\%INI_SrcIcon%" copy /y "%ROOT%\%INI_SrcIcon%" "%ICO%" >nul 2>&1

cls
echo.
echo   %C_FIRE%####%C_RST%   %C_ICE%##   ##  ######   ####%C_RST%     %C_DIM%%INI_Publisher%%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%##   ##    ##    ##%C_RST%        %C_ICE%AVIS ^& CBORD v%INI_Version%%C_RST%
echo  %C_FIRE%######%C_RST%  %C_ICE% ## ##     ##     ####%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%  ###    ######      ##%C_RST%
echo  %C_FIRE%##  ##%C_RST%  %C_ICE%   #     ######   ####%C_RST%
echo.

if not exist "%EXT%\%INI_AvisDll%" (
    echo   %C_ERR%[ERROR] Missing %EXT%\%INI_AvisDll%%C_RST%
    pause
    exit /b 1
)
if not exist "%EXT%\%INI_CbordDll%" (
    echo   %C_ERR%[ERROR] Missing %EXT%\%INI_CbordDll%%C_RST%
    pause
    exit /b 1
)

:: Prompt for .php file association
set "ASSOC_PHP=0"
echo   %C_ICE%?%C_RST% %INI_PromptText%
choice /C YN /N /M "    Press [Y] for Yes or [N] for No: "
if not errorlevel 2 set "ASSOC_PHP=1"
echo.

:: Step 1: Embed icon into DLLs and add EXT to Machine PATH
echo   %C_ICE%[1/4]%C_RST% Embedding %C_FIRE%%INI_ExtIcon%%C_RST% into DLLs and updating Machine PATH...
if exist "%ICO%" (
    set "AVIS_TARGET=%EXT%\%INI_AvisDll%"
    set "CBORD_TARGET=%EXT%\%INI_CbordDll%"
    powershell -NoProfile -ExecutionPolicy Bypass -Command ^
        "Add-Type -AssemblyName System.Drawing;" ^
        "$ico=$env:ICO; $src=[Drawing.Image]::FromFile($ico); $sizes=@(16,32,48,256); $msList=@();" ^
        "foreach($s in $sizes){$b=New-Object Drawing.Bitmap($s,$s);$g=[Drawing.Graphics]::FromImage($b);$g.InterpolationMode='HighQualityBicubic';$g.DrawImage($src,0,0,$s,$s);$g.Dispose();$m=New-Object IO.MemoryStream;$b.Save($m,[Drawing.Imaging.ImageFormat]::Png);$b.Dispose();$msList+=,$m.ToArray();$m.Dispose()};" ^
        "$src.Dispose();" ^
        "$fs=[IO.File]::Create($ico);$bw=New-Object IO.BinaryWriter($fs);$bw.Write([uint16]0);$bw.Write([uint16]1);$bw.Write([uint16]$sizes.Count);" ^
        "$off=6+(16*$sizes.Count);for($i=0;$i -lt $sizes.Count;$i++){$sz=if($sizes[$i] -eq 256){0}else{[byte]$sizes[$i]};$bw.Write([byte]$sz);$bw.Write([byte]$sz);$bw.Write([byte]0);$bw.Write([byte]0);$bw.Write([uint16]1);$bw.Write([uint16]32);$bw.Write([uint32]$msList[$i].Length);$bw.Write([uint32]$off);$off+=$msList[$i].Length};" ^
        "foreach($d in $msList){$bw.Write($d)};$bw.Close();$fs.Close();" ^
        "$sig='[DllImport(\"kernel32.dll\",SetLastError=true)]public static extern IntPtr BeginUpdateResource(string p,bool b);[DllImport(\"kernel32.dll\",SetLastError=true)]public static extern bool UpdateResource(IntPtr h,IntPtr t,IntPtr n,ushort l,byte[] d,uint c);[DllImport(\"kernel32.dll\",SetLastError=true)]public static extern bool EndUpdateResource(IntPtr h,bool d);';" ^
        "$k=Add-Type -MemberDefinition $sig -Name K32Ico -PassThru;" ^
        "foreach($dll in @($env:AVIS_TARGET,$env:CBORD_TARGET)){" ^
        "  $h=$k::BeginUpdateResource($dll,$false);" ^
        "  if($h -ne [IntPtr]::Zero){" ^
        "    $grp=New-Object IO.MemoryStream;$gw=New-Object IO.BinaryWriter($grp);$gw.Write([uint16]0);$gw.Write([uint16]1);$gw.Write([uint16]$sizes.Count);" ^
        "    for($i=0;$i -lt $sizes.Count;$i++){$id=[uint16]($i+1);$k::UpdateResource($h,[IntPtr]3,[IntPtr]$id,1033,$msList[$i],[uint32]$msList[$i].Length)|Out-Null;$sz=if($sizes[$i] -eq 256){0}else{[byte]$sizes[$i]};$gw.Write([byte]$sz);$gw.Write([byte]$sz);$gw.Write([byte]0);$gw.Write([byte]0);$gw.Write([uint16]1);$gw.Write([uint16]32);$gw.Write([uint32]$msList[$i].Length);$gw.Write([uint16]$id)};" ^
        "    $gb=$grp.ToArray();$k::UpdateResource($h,[IntPtr]14,[IntPtr]101,1033,$gb,[uint32]$gb.Length)|Out-Null;$k::EndUpdateResource($h,$false)|Out-Null" ^
        "  }" ^
        "}" >nul 2>&1
)

for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path /reg:64 2^>nul') do set "CUR_PATH=%%B"
echo ";!CUR_PATH!;" | find /i ";%EXT%;" >nul
if errorlevel 1 (
    reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "!CUR_PATH!;%EXT%" /reg:64 >nul 2>&1
)

:: Step 2: Purge old keys, expand all {{Tokens}} from install.ini, and import install.reg
echo   %C_ICE%[2/4]%C_RST% Applying registry entries from %C_FIRE%install.reg%C_RST%...
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_AVIS" /f >nul 2>&1
reg delete "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f /reg:64 >nul 2>&1
reg delete "HKLM\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\Mercwar_CBORD" /f >nul 2>&1

set "R_ROOT=%ROOT:\=\\%"
set "R_EXT=%EXT:\=\\%"
set "R_SYS=%SystemRoot:\=\\%\\System32"
set "REG_OUT=%TEMP%\mercwar_install.reg"

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "$txt = [IO.File]::ReadAllText($env:REG_SRC);" ^
    "$txt = $txt.Replace('{{ROOT}}', $env:R_ROOT).Replace('{{EXT}}', $env:R_EXT).Replace('{{SYS}}', $env:R_SYS);" ^
    "Get-ChildItem env:INI_* | ForEach-Object { $k = $_.Name.Substring(4); $txt = $txt.Replace('{{' + $k + '}}', $_.Value) };" ^
    "[IO.File]::WriteAllText($env:REG_OUT, $txt, [Text.Encoding]::Unicode);"

if "%ASSOC_PHP%"=="1" (
    (
        echo.
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php]
        echo @="%INI_AvisPhpProgId%"
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php\DefaultIcon]
        echo @="%R_EXT%\\%INI_CbordDll%,-101"
        echo [HKEY_LOCAL_MACHINE\SOFTWARE\Classes\.php\OpenWithProgids]
        echo "%INI_AvisPhpProgId%"=""
        echo [HKEY_CURRENT_USER\Software\Microsoft\Windows\CurrentVersion\Explorer\FileExts\.php\OpenWithProgids]
        echo "%INI_AvisPhpProgId%"=""
    ) >> "%REG_OUT%"
)

reg import "%REG_OUT%" /reg:64 >nul 2>&1
if errorlevel 1 (
    echo   %C_ERR%[ERROR] reg import failed. Check %REG_OUT%%C_RST%
    pause
    exit /b 1
)
del /f /q "%REG_OUT%" >nul 2>&1

:: Step 3: Generate standalone uninstallers from INI settings
echo   %C_ICE%[3/4]%C_RST% Generating %C_FIRE%%INI_AvisBat%%C_RST% and %C_FIRE%%INI_CbordBat%%C_RST%...
(
    echo @echo off
    echo setlocal EnableDelayedExpansion
    echo net session ^>nul 2^>^&1 ^|^| ^(echo Set UAC = CreateObject^("Shell.Application"^)^>"%%TEMP%%\u.vbs"^&echo UAC.ShellExecute "%%~f0","","","runas",1^>^>"%%TEMP%%\u.vbs"^&cscript //nologo "%%TEMP%%\u.vbs"^&del "%%TEMP%%\u.vbs"^&exit /b^)
    echo reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v %INI_AvisCmd% /f /reg:64 ^>nul 2^>^&1
    echo set "EXT_DIR=%%~dp0"
    echo if "%%EXT_DIR:~-1%%"=="\" set "EXT_DIR=%%EXT_DIR:~0,-1%%"
    echo for /f "tokens=2*" %%%%A in ^('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path /reg:64 2^^^>nul'^) do set "P=%%%%B"
    echo if defined P ^(
    echo     set "P=;!P!;"
    echo     set "P=!P:;%%EXT_DIR%%;=;!"
    echo     set "P=!P:~1,-1!"
    echo     reg add "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /f /v Path /t REG_EXPAND_SZ /d "!P!" /reg:64 ^>nul 2^>^&1
    echo ^)
    echo for %%%%K in ^("HKLM\SOFTWARE\Classes\%INI_AvisProgId%" "HKLM\SOFTWARE\Classes\%INI_AvisPhpProgId%" "HKCU\Software\Classes\%INI_AvisPhpProgId%" "HKLM\SOFTWARE\Classes\.avis" "HKCU\Software\Classes\.avis" "HKLM\SOFTWARE\Classes\.php" "HKCU\Software\Classes\.php" "HKLM\SOFTWARE\Classes\Applications\rundll32.exe" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\%INI_AvisDll%" "HKLM\SOFTWARE\Mercwar\AVIS" "%INI_AvisKey%"^) do reg delete %%%%K /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\Classes\SystemFileAssociations\.php\shell\RunWithAvis" /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\Classes\SystemFileAssociations\.avis\shell\RunWithAvis" /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\RegisteredApplications" /v "AVIS" /f /reg:64 ^>nul 2^>^&1
    echo "%%SystemRoot%%\System32\rundll32.exe" "%%EXT_DIR%%\%INI_CbordDll%",%INI_CbordEntry% SendMessageTimeoutA^(65535, 26, 0, "Environment", 2, 1000, 0^) ^>nul 2^>^&1
    echo ie4uinit.exe -ClearIconCache ^>nul 2^>^&1
    echo ie4uinit.exe -show ^>nul 2^>^&1
    echo echo %INI_AvisDisplay% uninstalled. ^& pause
) > "%EXT%\%INI_AvisBat%"

(
    echo @echo off
    echo setlocal EnableDelayedExpansion
    echo net session ^>nul 2^>^&1 ^|^| ^(echo Set UAC = CreateObject^("Shell.Application"^)^>"%%TEMP%%\u.vbs"^&echo UAC.ShellExecute "%%~f0","","","runas",1^>^>"%%TEMP%%\u.vbs"^&cscript //nologo "%%TEMP%%\u.vbs"^&del "%%TEMP%%\u.vbs"^&exit /b^)
    echo reg delete "HKCU\Software\Microsoft\Command Processor" /v AutoRun /f ^>nul 2^>^&1
    echo reg delete "HKLM\SOFTWARE\Microsoft\Command Processor" /v AutoRun /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v %INI_CbordCmd% /f /reg:64 ^>nul 2^>^&1
    echo reg delete "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v %INI_CboardCmd% /f /reg:64 ^>nul 2^>^&1
    echo set "EXT_DIR=%%~dp0"
    echo if "%%EXT_DIR:~-1%%"=="\" set "EXT_DIR=%%EXT_DIR:~0,-1%%"
    echo del /f /q "%%EXT_DIR%%\cbord.cmd" "%%EXT_DIR%%\cboard.cmd" ^>nul 2^>^&1
    echo for %%%%K in ^("HKLM\SOFTWARE\Classes\%INI_CbordProgId%" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\%INI_CbordDll%" "HKLM\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\cbord.exe" "%INI_CbordKey%"^) do reg delete %%%%K /f /reg:64 ^>nul 2^>^&1
    echo "%%SystemRoot%%\System32\rundll32.exe" "%%EXT_DIR%%\%INI_CbordDll%",%INI_CbordEntry% SendMessageTimeoutA^(65535, 26, 0, "Environment", 2, 1000, 0^) ^>nul 2^>^&1
    echo ie4uinit.exe -show ^>nul 2^>^&1
    echo echo %INI_CbordDisplay% uninstalled. ^& pause
) > "%EXT%\%INI_CbordBat%"

:: Step 4: Instant Windows Shell, Icon & Environment broadcast via cbord.dll
echo   %C_ICE%[4/4]%C_RST% Broadcasting shell and icon changes...
"%SystemRoot%\System32\rundll32.exe" "%EXT%\%INI_CbordDll%",%INI_CbordEntry% SHChangeNotify(134217728, 0, 0, 0) >nul 2>&1
"%SystemRoot%\System32\rundll32.exe" "%EXT%\%INI_CbordDll%",%INI_CbordEntry% SendMessageTimeoutA(65535, 26, 0, "Environment", 2, 1000, 0) >nul 2>&1
ie4uinit.exe -ClearIconCache >nul 2>&1
ie4uinit.exe -show >nul 2>&1

echo.
if "%ASSOC_PHP%"=="1" (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextPhp%
) else (
    echo   %C_OK%[DONE]%C_RST% %INI_DoneTextNoPhp%
)
echo.
pause
exit /b 0
