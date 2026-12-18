#ifndef AVIS_REG_EXPORTS
#define AVIS_REG_EXPORTS
#endif
#define COBJMACROS
#include "avis_reg.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <shlobj.h>
#include <objbase.h>

wchar_t* Reg_ToWide(const char* utf8);
void     Reg_Free(void* p);

AVIS_REG_API int AVIS_CALL AvisReg_RegisterFileAssocW(const wchar_t* wExt, const wchar_t* wProgId, const wchar_t* wDescription, const wchar_t* wExePath, const wchar_t* wIconPath) {
    if (!wExt || !wExt[0] || !wProgId || !wProgId[0] || !wExePath || !wExePath[0]) return 0;

    wchar_t extKey[128] = {0};
    if (wExt[0] == L'.') wsprintfW(extKey, L"Software\\Classes\\%s", wExt);
    else wsprintfW(extKey, L"Software\\Classes\\.%s", wExt);

    if (!AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, extKey, NULL, wProgId)) return 0;

    wchar_t progKey[256] = {0};
    wsprintfW(progKey, L"Software\\Classes\\%s", wProgId);
    AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, progKey, NULL, (wDescription && wDescription[0]) ? wDescription : wProgId);

    if (wIconPath && wIconPath[0]) {
        wchar_t iconKey[320] = {0};
        wsprintfW(iconKey, L"Software\\Classes\\%s\\DefaultIcon", wProgId);
        AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, iconKey, NULL, wIconPath);
    }

    wchar_t cmdKey[320] = {0};
    wchar_t cmdVal[640] = {0};
    wsprintfW(cmdKey, L"Software\\Classes\\%s\\shell\\open\\command", wProgId);
    wsprintfW(cmdVal, L"\"%s\" \"%%1\"", wExePath);
    if (!AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, cmdKey, NULL, cmdVal)) return 0;

    SHChangeNotify(SHCNE_ASSOCCHANGED, SHCNF_IDLIST, NULL, NULL);
    return 1;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterFileAssocA(const char* utf8Ext, const char* utf8ProgId, const char* utf8Description, const char* utf8ExePath, const char* utf8IconPath) {
    wchar_t* wExt  = Reg_ToWide(utf8Ext);
    wchar_t* wProg = Reg_ToWide(utf8ProgId);
    wchar_t* wDesc = Reg_ToWide(utf8Description ? utf8Description : "");
    wchar_t* wExe  = Reg_ToWide(utf8ExePath);
    wchar_t* wIcon = (utf8IconPath && utf8IconPath[0]) ? Reg_ToWide(utf8IconPath) : NULL;
    int ok = AvisReg_RegisterFileAssocW(wExt, wProg, wDesc, wExe, wIcon);
    Reg_Free(wIcon); Reg_Free(wExe); Reg_Free(wDesc); Reg_Free(wProg); Reg_Free(wExt);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterUriProtocolW(const wchar_t* wScheme, const wchar_t* wDescription, const wchar_t* wExePath) {
    if (!wScheme || !wScheme[0] || !wExePath || !wExePath[0]) return 0;

    wchar_t baseKey[256] = {0};
    wsprintfW(baseKey, L"Software\\Classes\\%s", wScheme);

    wchar_t descBuf[256] = {0};
    if (wDescription && wDescription[0]) lstrcpynW(descBuf, wDescription, 256);
    else wsprintfW(descBuf, L"URL:%s Protocol", wScheme);

    if (!AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, baseKey, NULL, descBuf)) return 0;
    AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, baseKey, L"URL Protocol", L"");

    wchar_t iconKey[320] = {0};
    wchar_t iconVal[640] = {0};
    wsprintfW(iconKey, L"Software\\Classes\\%s\\DefaultIcon", wScheme);
    wsprintfW(iconVal, L"\"%s\",0", wExePath);
    AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, iconKey, NULL, iconVal);

    wchar_t cmdKey[320] = {0};
    wchar_t cmdVal[640] = {0};
    wsprintfW(cmdKey, L"Software\\Classes\\%s\\shell\\open\\command", wScheme);
    wsprintfW(cmdVal, L"\"%s\" \"%%1\"", wExePath);
    return AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, cmdKey, NULL, cmdVal);
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterUriProtocolA(const char* utf8Scheme, const char* utf8Description, const char* utf8ExePath) {
    wchar_t* wSch  = Reg_ToWide(utf8Scheme);
    wchar_t* wDesc = (utf8Description && utf8Description[0]) ? Reg_ToWide(utf8Description) : NULL;
    wchar_t* wExe  = Reg_ToWide(utf8ExePath);
    int ok = AvisReg_RegisterUriProtocolW(wSch, wDesc, wExe);
    Reg_Free(wExe); Reg_Free(wDesc); Reg_Free(wSch);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterContextMenuW(const wchar_t* wTargetClass, const wchar_t* wVerbKey, const wchar_t* wMenuLabel, const wchar_t* wCmdLine, const wchar_t* wIconPath) {
    if (!wTargetClass || !wTargetClass[0] || !wVerbKey || !wVerbKey[0] || !wCmdLine || !wCmdLine[0]) return 0;

    wchar_t verbPath[320] = {0};
    wsprintfW(verbPath, L"Software\\Classes\\%s\\shell\\%s", wTargetClass, wVerbKey);

    if (!AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, verbPath, NULL, (wMenuLabel && wMenuLabel[0]) ? wMenuLabel : wVerbKey)) return 0;
    if (wIconPath && wIconPath[0]) AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, verbPath, L"Icon", wIconPath);

    wchar_t cmdPath[360] = {0};
    wsprintfW(cmdPath, L"%s\\command", verbPath);
    return AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, cmdPath, NULL, wCmdLine);
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterContextMenuA(const char* utf8TargetClass, const char* utf8VerbKey, const char* utf8MenuLabel, const char* utf8CmdLine, const char* utf8IconPath) {
    wchar_t* wCls  = Reg_ToWide(utf8TargetClass);
    wchar_t* wVerb = Reg_ToWide(utf8VerbKey);
    wchar_t* wLbl  = Reg_ToWide(utf8MenuLabel ? utf8MenuLabel : "");
    wchar_t* wCmd  = Reg_ToWide(utf8CmdLine);
    wchar_t* wIcon = (utf8IconPath && utf8IconPath[0]) ? Reg_ToWide(utf8IconPath) : NULL;
    int ok = AvisReg_RegisterContextMenuW(wCls, wVerb, wLbl, wCmd, wIcon);
    Reg_Free(wIcon); Reg_Free(wCmd); Reg_Free(wLbl); Reg_Free(wVerb); Reg_Free(wCls);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterStartupAppW(const wchar_t* wAppName, const wchar_t* wCmdLine, int enable) {
    if (!wAppName || !wAppName[0]) return 0;
    const wchar_t* runKey = L"Software\\Microsoft\\Windows\\CurrentVersion\\Run";
    if (!enable) return AvisReg_DeleteValueW(AVIS_HKEY_CURRENT_USER, runKey, wAppName);
    if (!wCmdLine || !wCmdLine[0]) return 0;
    return AvisReg_WriteStrW(AVIS_HKEY_CURRENT_USER, runKey, wAppName, wCmdLine);
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterStartupAppA(const char* utf8AppName, const char* utf8CmdLine, int enable) {
    wchar_t* wApp = Reg_ToWide(utf8AppName);
    wchar_t* wCmd = (utf8CmdLine && utf8CmdLine[0]) ? Reg_ToWide(utf8CmdLine) : NULL;
    int ok = AvisReg_RegisterStartupAppW(wApp, wCmd, enable);
    Reg_Free(wCmd); Reg_Free(wApp);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterUninstallerW(
    const wchar_t* wAppId, const wchar_t* wDisplayName, const wchar_t* wVersion,
    const wchar_t* wPublisher, const wchar_t* wInstallDir, const wchar_t* wUninstallCmd,
    const wchar_t* wIconPath, int machineScope)
{
    if (!wAppId || !wAppId[0] || !wDisplayName || !wDisplayName[0]) return 0;
    uint64_t root = machineScope ? AVIS_HKEY_LOCAL_MACHINE : AVIS_HKEY_CURRENT_USER;

    wchar_t uninstKey[320] = {0};
    wsprintfW(uninstKey, L"Software\\Microsoft\\Windows\\CurrentVersion\\Uninstall\\%s", wAppId);

    if (!AvisReg_WriteStrW(root, uninstKey, L"DisplayName", wDisplayName)) return 0;
    if (wVersion && wVersion[0])           AvisReg_WriteStrW(root, uninstKey, L"DisplayVersion", wVersion);
    if (wPublisher && wPublisher[0])       AvisReg_WriteStrW(root, uninstKey, L"Publisher", wPublisher);
    if (wInstallDir && wInstallDir[0])     AvisReg_WriteStrW(root, uninstKey, L"InstallLocation", wInstallDir);
    if (wUninstallCmd && wUninstallCmd[0]) AvisReg_WriteStrW(root, uninstKey, L"UninstallString", wUninstallCmd);
    if (wIconPath && wIconPath[0])         AvisReg_WriteStrW(root, uninstKey, L"DisplayIcon", wIconPath);
    AvisReg_WriteDwordW(root, uninstKey, L"NoModify", 1);
    AvisReg_WriteDwordW(root, uninstKey, L"NoRepair", 1);
    return 1;
}

AVIS_REG_API int AVIS_CALL AvisReg_RegisterUninstallerA(
    const char* utf8AppId, const char* utf8DisplayName, const char* utf8Version,
    const char* utf8Publisher, const char* utf8InstallDir, const char* utf8UninstallCmd,
    const char* utf8IconPath, int machineScope)
{
    wchar_t* wId   = Reg_ToWide(utf8AppId);
    wchar_t* wName = Reg_ToWide(utf8DisplayName);
    wchar_t* wVer  = Reg_ToWide(utf8Version ? utf8Version : "");
    wchar_t* wPub  = Reg_ToWide(utf8Publisher ? utf8Publisher : "");
    wchar_t* wDir  = Reg_ToWide(utf8InstallDir ? utf8InstallDir : "");
    wchar_t* wCmd  = Reg_ToWide(utf8UninstallCmd ? utf8UninstallCmd : "");
    wchar_t* wIcon = Reg_ToWide(utf8IconPath ? utf8IconPath : "");
    int ok = AvisReg_RegisterUninstallerW(wId, wName, wVer, wPub, wDir, wCmd, wIcon, machineScope);
    Reg_Free(wIcon); Reg_Free(wCmd); Reg_Free(wDir); Reg_Free(wPub); Reg_Free(wVer); Reg_Free(wName); Reg_Free(wId);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_UnregisterAppW(const wchar_t* wAppId, int machineScope) {
    if (!wAppId || !wAppId[0]) return 0;
    uint64_t root = machineScope ? AVIS_HKEY_LOCAL_MACHINE : AVIS_HKEY_CURRENT_USER;
    wchar_t uninstKey[320] = {0};
    wsprintfW(uninstKey, L"Software\\Microsoft\\Windows\\CurrentVersion\\Uninstall\\%s", wAppId);
    return AvisReg_DeleteKeyW(root, uninstKey);
}

AVIS_REG_API int AVIS_CALL AvisReg_UnregisterAppA(const char* utf8AppId, int machineScope) {
    wchar_t* wId = Reg_ToWide(utf8AppId);
    int ok = AvisReg_UnregisterAppW(wId, machineScope);
    Reg_Free(wId);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_CreateShortcutW(
    const wchar_t* wLnkPath, const wchar_t* wTargetExe, const wchar_t* wArgs,
    const wchar_t* wWorkDir, const wchar_t* wIconPath, const wchar_t* wDesc)
{
    if (!wLnkPath || !wLnkPath[0] || !wTargetExe || !wTargetExe[0]) return 0;

    HRESULT hrInit = CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);
    IShellLinkW* psl = NULL;
    HRESULT hr = CoCreateInstance(&CLSID_ShellLink, NULL, CLSCTX_INPROC_SERVER, &IID_IShellLinkW, (void**)&psl);
    int ok = 0;

    if (SUCCEEDED(hr) && psl) {
        IShellLinkW_SetPath(psl, wTargetExe);
        if (wArgs && wArgs[0])         IShellLinkW_SetArguments(psl, wArgs);
        if (wWorkDir && wWorkDir[0])   IShellLinkW_SetWorkingDirectory(psl, wWorkDir);
        if (wDesc && wDesc[0])         IShellLinkW_SetDescription(psl, wDesc);
if (wIconPath && wIconPath[0]) IShellLinkW_SetIconLocation(psl, wIconPath, 0);
IPersistFile* ppf = NULL;
if (SUCCEEDED(IShellLinkW_QueryInterface(psl, &IID_IPersistFile, (void**)&ppf)) && ppf) {
if (SUCCEEDED(IPersistFile_Save(ppf, wLnkPath, TRUE))) ok = 1;
IPersistFile_Release(ppf);
}
IShellLinkW_Release(psl);
}
if (SUCCEEDED(hrInit)) CoUninitialize();
return ok;
}
AVIS_REG_API int AVIS_CALL AvisReg_CreateShortcutA(
const char* utf8LnkPath, const char* utf8TargetExe, const char* utf8Args,
const char* utf8WorkDir, const char* utf8IconPath, const char* utf8Desc)
{
wchar_t* wLnk  = Reg_ToWide(utf8LnkPath);
wchar_t* wExe  = Reg_ToWide(utf8TargetExe);
wchar_t* wArgs = (utf8Args && utf8Args[0]) ? Reg_ToWide(utf8Args) : NULL;
wchar_t* wDir  = (utf8WorkDir && utf8WorkDir[0]) ? Reg_ToWide(utf8WorkDir) : NULL;
wchar_t* wIcon = (utf8IconPath && utf8IconPath[0]) ? Reg_ToWide(utf8IconPath) : NULL;
wchar_t* wDesc = (utf8Desc && utf8Desc[0]) ? Reg_ToWide(utf8Desc) : NULL;
int ok = AvisReg_CreateShortcutW(wLnk, wExe, wArgs, wDir, wIcon, wDesc);
Reg_Free(wDesc); Reg_Free(wIcon); Reg_Free(wDir); Reg_Free(wArgs); Reg_Free(wExe); Reg_Free(wLnk);
return ok;
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
(void)lpvReserved;
if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
return TRUE;
}