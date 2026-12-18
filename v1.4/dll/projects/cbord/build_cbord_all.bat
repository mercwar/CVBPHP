@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title CBORD Full Windows.h Static-Lib + DLL Builder

for /f %%E in ('echo prompt $E^| cmd') do set "ESC=%%E"
set "C_RST=%ESC%[0m"
set "C_CYN=%ESC%[96m"
set "C_BLU=%ESC%[94m"
set "C_GRN=%ESC%[92m"
set "C_YLW=%ESC%[93m"
set "C_RED=%ESC%[91m"
set "C_GRY=%ESC%[90m"
set "C_WHT=%ESC%[97m"

set "MOD=cbord"
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%" || exit /b 1

for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"
set "GEN_DIR=%ROOT%\win32_gen"
set "LIB_DIR=%ROOT%\lib"
set "BIN_DIR=%ROOT%\bin"
set "OBJ_DIR=%ROOT%\obj_cbord"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  CBORD FULL WINDOWS.H -> 3 STATIC LIBS -> UNIFIED CBORD.DLL BUILDER       %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

taskkill /F /IM rundll32.exe >nul 2>&1

:: [0/5] MSVC x64
echo %C_BLU%[0/5]%C_RST% %C_WHT%Initializing MSVC x64 toolchain...%C_RST%
if /i not "%VSCMD_ARG_TGT_ARCH%"=="x64" call :init_msvc
where cl.exe >nul 2>&1 || (echo %C_RED%MSVC not found%C_RST% & pause & exit /b 1)
echo   %C_GRN%✔ [OK]%C_RST% MSVC x64 toolchain ready.

if not exist "%GEN_DIR%" mkdir "%GEN_DIR%"
if not exist "%LIB_DIR%" mkdir "%LIB_DIR%"
if not exist "%BIN_DIR%" mkdir "%BIN_DIR%"
if exist "%OBJ_DIR%" rd /s /q "%OBJ_DIR%"
mkdir "%OBJ_DIR%"
for %%S in (header lib def dll) do if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul

:: [1/5] Preprocess full Windows.h + Dump System32 Exports
echo %C_BLU%[1/5]%C_RST% %C_WHT%Expanding full Windows.h via cl.exe /EP ^& dumping System32 exports...%C_RST%
type nul > "%GEN_DIR%\exports.txt"
for %%M in (kernel32 user32 gdi32 advapi32 shell32 ole32 oleaut32 comctl32 comdlg32 ws2_32 winmm shlwapi uxtheme dwmapi dbghelp version) do (
    if exist "%SystemRoot%\System32\%%M.dll" (
        echo DLL_MODULE:%%M>>"%GEN_DIR%\exports.txt"
        dumpbin.exe /exports "%SystemRoot%\System32\%%M.dll" >>"%GEN_DIR%\exports.txt" 2>nul
    )
)

(
    echo #define _WIN32_WINNT 0x0A00
    echo #define WINVER 0x0A00
    echo #include ^<winsock2.h^>
    echo #include ^<windows.h^>
    echo #include ^<commctrl.h^>
    echo #include ^<commdlg.h^>
    echo #include ^<shellapi.h^>
    echo #include ^<shlobj.h^>
    echo #include ^<shlwapi.h^>
    echo #include ^<objbase.h^>
    echo #include ^<uxtheme.h^>
    echo #include ^<dwmapi.h^>
    echo #include ^<mmsystem.h^>
    echo #include ^<dbghelp.h^>
) > "%OBJ_DIR%\full_win32.c"

cl.exe /nologo /EP "%OBJ_DIR%\full_win32.c" > "%GEN_DIR%\win_flat.h" 2>nul
cl.exe /nologo /EP /d1PP "%OBJ_DIR%\full_win32.c" | findstr /b /c:"#define " > "%GEN_DIR%\win_defs.h" 2>nul
echo   %C_GRN%✔ [OK]%C_RST% Full Windows.h expanded.

:: [2/5] Compile Multi-File cbord_gen.exe & Emit 3 Static Lib Sources
echo %C_BLU%[2/5]%C_RST% %C_WHT%Building multi-file cbord_gen.exe ^& emitting types/consts/funcs sources...%C_RST%
cl.exe /nologo /O2 /W3 /MD /D_CRT_SECURE_NO_WARNINGS ^
    "%ROOT%\cbord_gen_main.c" "%ROOT%\cbord_gen_parse.c" "%ROOT%\cbord_gen_emit.c" ^
    /Fe:"%OBJ_DIR%\cbord_gen.exe" /Fo:"%OBJ_DIR%\\" >"%OBJ_DIR%\gen_build.log" 2>&1 || (
    type "%OBJ_DIR%\gen_build.log" & pause & exit /b 1
)

"%OBJ_DIR%\cbord_gen.exe" "%GEN_DIR%\exports.txt" "%GEN_DIR%\win_flat.h" "%GEN_DIR%\win_defs.h" "%GEN_DIR%" || (
    echo %C_RED%cbord_gen.exe failed%C_RST% & pause & exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Generated cbord_types.c, cbord_consts.c, cbord_funcs.c

:: [3/5] Compile Each Generated Source Into Its Own Static .LIB
echo %C_BLU%[3/5]%C_RST% %C_WHT%Compiling cbord_types.lib, cbord_consts.lib, and cbord_funcs.lib...%C_RST%
for %%S in (cbord_types cbord_consts cbord_funcs) do (
    cl.exe /nologo /c /MD /O1 /bigobj /D_CRT_SECURE_NO_WARNINGS /I"%GEN_DIR%" "%GEN_DIR%\%%S.c" /Fo:"%OBJ_DIR%\%%S.obj" >"%OBJ_DIR%\%%S.log" 2>&1 || (
        echo %C_RED%Failed compiling %%S.c%C_RST% & type "%OBJ_DIR%\%%S.log" & pause & exit /b 1
    )
    lib.exe /nologo /MACHINE:X64 "%OBJ_DIR%\%%S.obj" /OUT:"%LIB_DIR%\%%S.lib" >nul
    echo   %C_GRN%✔%C_RST% Built static library: %C_CYN%%%S.lib%C_RST%
)

:: [4/5] Compile Router cbord_dll.c & Link Unified cbord.dll
echo %C_BLU%[4/5]%C_RST% %C_WHT%Linking unified cbord.dll from static libs...%C_RST%
cl.exe /nologo /c /MD /O2 /W3 /D_CRT_SECURE_NO_WARNINGS /I"%GEN_DIR%" /I"%ROOT%" "%ROOT%\cbord_dll.c" /Fo:"%OBJ_DIR%\cbord_dll.obj" >"%OBJ_DIR%\router.log" 2>&1 || (
    type "%OBJ_DIR%\router.log" & pause & exit /b 1
)

link.exe /nologo /DLL /MACHINE:X64 /DEF:"%GEN_DIR%\cbord.def" ^
    /IMPLIB:"%LIB_DIR%\cbord.lib" ^
    /OUT:"%BIN_DIR%\cbord.dll" ^
    "%OBJ_DIR%\cbord_dll.obj" ^
    "%LIB_DIR%\cbord_types.lib" ^
    "%LIB_DIR%\cbord_consts.lib" ^
    "%LIB_DIR%\cbord_funcs.lib" ^
    kernel32.lib user32.lib >"%OBJ_DIR%\link.log" 2>&1 || (
    type "%OBJ_DIR%\link.log" & pause & exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Linked unified cbord.dll successfully.

:: [5/5] Deploy to ext\redist\ & Clean Intermediates
echo %C_BLU%[5/5]%C_RST% %C_WHT%Deploying cbord artifacts to ext\redist\...%C_RST%
rd /s /q "%OBJ_DIR%" >nul 2>&1
del /q "%LIB_DIR%\cbord.exp" "%EXT_DIR%\cbord.dll" "%EXT_DIR%\cbord.dll.old" >nul 2>&1

copy /y "%BIN_DIR%\cbord.dll" "%REDIST_DIR%\dll\cbord.dll" >nul
copy /y "%LIB_DIR%\cbord.lib" "%REDIST_DIR%\lib\cbord.lib" >nul
copy /y "%GEN_DIR%\cbord.def" "%REDIST_DIR%\def\cbord.def" >nul
copy /y "%GEN_DIR%\cbord_table.h" "%REDIST_DIR%\header\cbord_table.h" >nul

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [SUCCESS] Full Windows.h cbord.dll + 3 static libs deployed!             %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\cbord.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIBS   :%C_RST% %C_CYN%cbord_types.lib + cbord_consts.lib + cbord_funcs.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\cbord_table.h%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
exit /b 0

:init_msvc
set "VS_PATH="
set "VSWHERE=%ProgramFiles(x86)%\Microsoft Visual Studio\Installer\vswhere.exe"
if not exist "%VSWHERE%" exit /b 1
for /f "usebackq tokens=*" %%I in (`"%VSWHERE%" -latest -products * -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath`) do set "VS_PATH=%%I"
if not defined VS_PATH exit /b 1
if exist "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" call "%VS_PATH%\VC\Auxiliary\Build\vcvars64.bat" >nul 2>&1
exit /b 0
