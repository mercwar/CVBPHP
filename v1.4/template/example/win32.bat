@echo off
if not defined cbord (
    for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v cbord 2^>nul') do set "cbord=%%B"
)

if not defined cbord (
    echo [ERROR] %%cbord%% is NOT installed in the registry. Run install.bat first.
    pause
    exit /b 1
)

echo [OK] Found cbord: %cbord%
%cbord% MessageBox(0, "I am CVBGOD, and I have given it to you!", "CBORD HEX", 0x00040040)
pause
