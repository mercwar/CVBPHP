@echo off
chcp 65001 >nul 2>&1
setlocal DisableDelayedExpansion
title WebView2 SDK Porter

:: ----------------------------------------------------------------------------
:: ANSI ESCAPE & COLOR PALETTE INITIALIZATION
:: ----------------------------------------------------------------------------
for /f %%E in ('echo prompt $E^| cmd') do set "ESC=%%E"
set "C_RST=%ESC%[0m"
set "C_CYN=%ESC%[96m"
set "C_BLU=%ESC%[94m"
set "C_GRN=%ESC%[92m"
set "C_YLW=%ESC%[93m"
set "C_RED=%ESC%[91m"
set "C_GRY=%ESC%[90m"
set "C_WHT=%ESC%[97m"

:: ----------------------------------------------------------------------------
:: DIRECTORY & PATH SETUP
:: ----------------------------------------------------------------------------
set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"
cd /d "%ROOT%" || (
    echo %C_RED%[ERROR]%C_RST% Cannot switch to "%ROOT%"
    pause
    exit /b 1
)

for %%I in ("%ROOT%\..\..\..") do set "BASE_DIR=%%~fI"
set "EXT_DIR=%BASE_DIR%\ext"
set "REDIST_DIR=%EXT_DIR%\redist"

echo.
echo %C_CYN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_CYN%║%C_WHT%  MICROSOFT WEBVIEW2 SDK X64 PORTER SCRIPT                                  %C_CYN%║%C_RST%
echo %C_CYN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo   %C_GRY%Project Root :%C_RST% %ROOT%
echo   %C_GRY%Redist Tree  :%C_RST% %REDIST_DIR%
echo.

:: ----------------------------------------------------------------------------
:: [0/3] LOCATE WEBVIEW2 SDK SOURCE PACKAGE
:: ----------------------------------------------------------------------------
echo %C_BLU%[0/3]%C_RST% %C_WHT%Locating WebView2 SDK source package...%C_RST%
set "WV2_PKG=%ROOT%\wv2-sdk"
if not exist "%WV2_PKG%\include\WebView2.h" set "WV2_PKG=C:\Mercwar-AI\dc2win\dc2win_bk\Dark-Com-2\packages\Microsoft.Web.WebView2\build\native"
if not exist "%WV2_PKG%\include\WebView2.h" set "WV2_PKG=C:\Mercwar-AI\dc2win\dc2win_bk\AVIS\dll\projects\wv2\wv2-sdk"

if not exist "%WV2_PKG%\include\WebView2.h" (
    echo   %C_RED%✖ [ERROR]%C_RST% WebView2.h not found in "%ROOT%\wv2-sdk" or Dark-Com-2 packages.
    pause
    exit /b 1
)
echo   %C_GRN%✔ [OK]%C_RST% Found SDK at %C_CYN%%WV2_PKG%%C_RST%
echo.

if not exist "%ROOT%\wv2-sdk\include" mkdir "%ROOT%\wv2-sdk\include"
if not exist "%ROOT%\wv2-sdk\lib" mkdir "%ROOT%\wv2-sdk\lib"
for %%S in (header lib def dll) do (
    if not exist "%REDIST_DIR%\%%S" mkdir "%REDIST_DIR%\%%S" 2>nul
)

:: ----------------------------------------------------------------------------
:: [1/3] PORT WEBVIEW2 HEADERS TO EXT\REDIST\HEADER\
:: ----------------------------------------------------------------------------
echo %C_BLU%[1/3]%C_RST% %C_WHT%Porting WebView2 headers...%C_RST%
if /i not "%WV2_PKG%"=="%ROOT%\wv2-sdk" (
    copy /y "%WV2_PKG%\include\WebView2.h" "%ROOT%\wv2-sdk\include\WebView2.h" >nul
    if exist "%WV2_PKG%\include\WebView2EnvironmentOptions.h" copy /y "%WV2_PKG%\include\WebView2EnvironmentOptions.h" "%ROOT%\wv2-sdk\include\" >nul
)
copy /y "%ROOT%\wv2-sdk\include\WebView2.h" "%REDIST_DIR%\header\WebView2.h" >nul
if exist "%ROOT%\wv2-sdk\include\WebView2EnvironmentOptions.h" (
    copy /y "%ROOT%\wv2-sdk\include\WebView2EnvironmentOptions.h" "%REDIST_DIR%\header\WebView2EnvironmentOptions.h" >nul
)
echo   %C_GRN%✔ [OK]%C_RST% Deployed WebView2 headers to %REDIST_DIR%\header\

:: ----------------------------------------------------------------------------
:: [2/3] PORT WEBVIEW2LOADER X64 IMPORT LIBS TO EXT\REDIST\LIB\
:: ----------------------------------------------------------------------------
echo %C_BLU%[2/3]%C_RST% %C_WHT%Porting WebView2Loader x64 import libs...%C_RST%
set "X64_DIR=%WV2_PKG%\x64"
if not exist "%X64_DIR%\WebView2Loader.dll.lib" set "X64_DIR=%WV2_PKG%\win-x64"
if not exist "%X64_DIR%\WebView2Loader.dll.lib" set "X64_DIR=%WV2_PKG%\lib"

if exist "%X64_DIR%\WebView2Loader.dll.lib" (
    if /i not "%X64_DIR%"=="%ROOT%\wv2-sdk\lib" copy /y "%X64_DIR%\WebView2Loader.dll.lib" "%ROOT%\wv2-sdk\lib\WebView2Loader.dll.lib" >nul
    copy /y "%ROOT%\wv2-sdk\lib\WebView2Loader.dll.lib" "%REDIST_DIR%\lib\WebView2Loader.dll.lib" >nul
    echo   %C_GRN%✔ [OK]%C_RST% Deployed WebView2Loader.dll.lib to %REDIST_DIR%\lib\
) else (
    echo   %C_RED%✖ [ERROR]%C_RST% WebView2Loader.dll.lib not found in "%X64_DIR%"
    pause
    exit /b 1
)
if exist "%X64_DIR%\WebView2LoaderStatic.lib" (
    if /i not "%X64_DIR%"=="%ROOT%\wv2-sdk\lib" copy /y "%X64_DIR%\WebView2LoaderStatic.lib" "%ROOT%\wv2-sdk\lib\WebView2LoaderStatic.lib" >nul
)

:: ----------------------------------------------------------------------------
:: [3/3] DEPLOY WEBVIEW2LOADER.DLL RUNTIME TO EXT\REDIST\DLL\
:: ----------------------------------------------------------------------------
echo %C_BLU%[3/3]%C_RST% %C_WHT%Deploying WebView2Loader.dll runtime...%C_RST%
set "LOADER_DLL="
for %%P in (
    "%X64_DIR%\WebView2Loader.dll"
    "%ROOT%\wv2-sdk\lib\WebView2Loader.dll"
    "%ROOT%\wv2-sdk\bin\WebView2Loader.dll"
    "%ROOT%\redist\WebView2Loader.dll"
    "%EXT_DIR%\WebView2Loader.dll"
    "%REDIST_DIR%\dll\WebView2Loader.dll"
    "C:\Mercwar-AI\dc2win\dc2win_bk\Dark-Com-2\packages\Microsoft.Web.WebView2\build\native\x64\WebView2Loader.dll"
    "C:\Mercwar-AI\dc2win\dc2win_bk\Dark-Com-2\packages\Microsoft.Web.WebView2\runtimes\win-x64\native\WebView2Loader.dll"
    "C:\Mercwar-AI\dc2win\dc2win_bk\AVIS\dll\projects\wv2\redist\WebView2Loader.dll"
) do (
    if not defined LOADER_DLL if exist %%P set "LOADER_DLL=%%~fP"
)

if exist "%LOADER_DLL%" (
    if /i not "%LOADER_DLL%"=="%ROOT%\wv2-sdk\lib\WebView2Loader.dll" (
        copy /y "%LOADER_DLL%" "%ROOT%\wv2-sdk\lib\WebView2Loader.dll" >nul
    )
    if /i not "%LOADER_DLL%"=="%REDIST_DIR%\dll\WebView2Loader.dll" (
        del /q "%REDIST_DIR%\dll\WebView2Loader.dll.old" >nul 2>&1
        del /q "%REDIST_DIR%\dll\WebView2Loader.dll" >nul 2>&1
        if exist "%REDIST_DIR%\dll\WebView2Loader.dll" (
            move /y "%REDIST_DIR%\dll\WebView2Loader.dll" "%REDIST_DIR%\dll\WebView2Loader.dll.old" >nul
        )
        copy /y "%LOADER_DLL%" "%REDIST_DIR%\dll\WebView2Loader.dll" >nul
    )
    echo   %C_GRN%✔ [OK]%C_RST% Deployed WebView2Loader.dll from %C_CYN%%LOADER_DLL%%C_RST%
) else (
    echo   %C_RED%✖ [ERROR]%C_RST% WebView2Loader.dll not found in wv2-sdk, redist, ext, or Dark-Com-2.
    pause
    exit /b 1
)

echo.
echo %C_GRN%╔══════════════════════════════════════════════════════════════════════════╗%C_RST%
echo %C_GRN%║%C_WHT%  [DONE] Ported Microsoft WebView2 x64 SDK ^& Runtime to ext\redist\       %C_GRN%║%C_RST%
echo %C_GRN%╠══════════════════════════════════════════════════════════════════════════╣%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%DLL    :%C_RST% %C_CYN%%REDIST_DIR%\dll\WebView2Loader.dll%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%LIB    :%C_RST% %C_CYN%%REDIST_DIR%\lib\WebView2Loader.dll.lib%C_RST%
echo %C_GRN%║%C_RST%  %C_GRY%HEADER :%C_RST% %C_CYN%%REDIST_DIR%\header\WebView2.h%C_RST%
echo %C_GRN%╚══════════════════════════════════════════════════════════════════════════╝%C_RST%
echo.
pause
endlocal
exit /b 0
