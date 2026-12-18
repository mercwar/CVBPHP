@echo off
setlocal
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "REDIST_DIR=%BASE_DIR%\ext\redist"

if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" (
    for /f "usebackq tokens=*" %%I in (`"%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath`) do (
        call "%%I\VC\Auxiliary\Build\vcvars64.bat" >nul 2>&1
    )
)

cl.exe /nologo /O2 /W3 /MD /LD /UTF-8 ^
    /I"%ROOT%" ^
    "%ROOT%\avis_menu.c" ^
    kernel32.lib user32.lib ^
    /Fe:"%REDIST_DIR%\dll\avis_menu.dll" ^
    /link /DEF:"%ROOT%\avis_menu.def" /IMPLIB:"%REDIST_DIR%\lib\avis_menu.lib"

copy /y "%ROOT%\avis_menu.h" "%REDIST_DIR%\header\" >nul
copy /y "%ROOT%\avis_menu.def" "%REDIST_DIR%\def\" >nul
del /q "%ROOT%\*.obj" "%REDIST_DIR%\dll\avis_menu.exp" "%REDIST_DIR%\dll\avis_menu.lib" >nul 2>&1
echo Built avis_menu.dll successfully!
pause
