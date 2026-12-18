#ifndef AVIS_REG_H
#define AVIS_REG_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_REG_EXPORTS)
  #define AVIS_REG_API __declspec(dllexport)
#else
  #define AVIS_REG_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#define AVIS_HKEY_CLASSES_ROOT   0x80000000ULL
#define AVIS_HKEY_CURRENT_USER   0x80000001ULL
#define AVIS_HKEY_LOCAL_MACHINE  0x80000002ULL
#define AVIS_HKEY_USERS          0x80000003ULL

#ifdef __cplusplus
extern "C" {
#endif

// 1. Core Registry Key & Value Operations (avis_reg_core.c)
AVIS_REG_API int      AVIS_CALL AvisReg_WriteStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wData);
AVIS_REG_API int      AVIS_CALL AvisReg_WriteStrA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, const char* utf8Data);
AVIS_REG_API int      AVIS_CALL AvisReg_WriteExpandStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wData);
AVIS_REG_API int      AVIS_CALL AvisReg_WriteDwordW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, uint32_t dwData);
AVIS_REG_API int      AVIS_CALL AvisReg_WriteDwordA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, uint32_t dwData);

AVIS_REG_API int      AVIS_CALL AvisReg_ReadStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, wchar_t* outBuf, int maxChars);
AVIS_REG_API int      AVIS_CALL AvisReg_ReadStrA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, char* outUtf8Buf, int maxBytes);
AVIS_REG_API uint32_t AVIS_CALL AvisReg_ReadDwordW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, uint32_t defaultVal);
AVIS_REG_API uint32_t AVIS_CALL AvisReg_ReadDwordA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, uint32_t defaultVal);

AVIS_REG_API int      AVIS_CALL AvisReg_KeyExistsW(uint64_t hRootKey, const wchar_t* wSubKey);
AVIS_REG_API int      AVIS_CALL AvisReg_KeyExistsA(uint64_t hRootKey, const char* utf8SubKey);
AVIS_REG_API int      AVIS_CALL AvisReg_DeleteValueW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName);
AVIS_REG_API int      AVIS_CALL AvisReg_DeleteValueA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName);
AVIS_REG_API int      AVIS_CALL AvisReg_DeleteKeyW(uint64_t hRootKey, const wchar_t* wSubKey);
AVIS_REG_API int      AVIS_CALL AvisReg_DeleteKeyA(uint64_t hRootKey, const char* utf8SubKey);

AVIS_REG_API int      AVIS_CALL AvisReg_ListSubKeysW(uint64_t hRootKey, const wchar_t* wSubKey, wchar_t* outBuf, int maxChars);
AVIS_REG_API int      AVIS_CALL AvisReg_ListSubKeysA(uint64_t hRootKey, const char* utf8SubKey, char* outUtf8Buf, int maxBytes);
AVIS_REG_API int      AVIS_CALL AvisReg_ListValuesW(uint64_t hRootKey, const wchar_t* wSubKey, wchar_t* outBuf, int maxChars);
AVIS_REG_API int      AVIS_CALL AvisReg_ListValuesA(uint64_t hRootKey, const char* utf8SubKey, char* outUtf8Buf, int maxBytes);

// 2. Full Windows & DOS Installation Engine (avis_reg_shell.c)
AVIS_REG_API int      AVIS_CALL AvisReg_SetEnvW(const wchar_t* wVarName, const wchar_t* wValue, int scopeMode); // 0=Process, 1=User, 2=Machine
AVIS_REG_API int      AVIS_CALL AvisReg_SetEnvA(const char* utf8VarName, const char* utf8Value, int scopeMode);
AVIS_REG_API int      AVIS_CALL AvisReg_GetEnvW(const wchar_t* wVarName, wchar_t* outBuf, int maxChars);
AVIS_REG_API int      AVIS_CALL AvisReg_GetEnvA(const char* utf8VarName, char* outUtf8Buf, int maxBytes);

AVIS_REG_API int      AVIS_CALL AvisReg_AddToPathW(const wchar_t* wDirPath, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_AddToPathA(const char* utf8DirPath, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_RemoveFromPathW(const wchar_t* wDirPath, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_RemoveFromPathA(const char* utf8DirPath, int machineScope);

AVIS_REG_API int      AVIS_CALL AvisReg_RegisterFileAssocW(const wchar_t* wExt, const wchar_t* wProgId, const wchar_t* wDescription, const wchar_t* wExePath, const wchar_t* wIconPath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterFileAssocA(const char* utf8Ext, const char* utf8ProgId, const char* utf8Description, const char* utf8ExePath, const char* utf8IconPath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterUriProtocolW(const wchar_t* wScheme, const wchar_t* wDescription, const wchar_t* wExePath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterUriProtocolA(const char* utf8Scheme, const char* utf8Description, const char* utf8ExePath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterContextMenuW(const wchar_t* wTargetClass, const wchar_t* wVerbKey, const wchar_t* wMenuLabel, const wchar_t* wCmdLine, const wchar_t* wIconPath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterContextMenuA(const char* utf8TargetClass, const char* utf8VerbKey, const char* utf8MenuLabel, const char* utf8CmdLine, const char* utf8IconPath);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterStartupAppW(const wchar_t* wAppName, const wchar_t* wCmdLine, int enable);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterStartupAppA(const char* utf8AppName, const char* utf8CmdLine, int enable);

AVIS_REG_API int      AVIS_CALL AvisReg_RegisterUninstallerW(const wchar_t* wAppId, const wchar_t* wDisplayName, const wchar_t* wVersion, const wchar_t* wPublisher, const wchar_t* wInstallDir, const wchar_t* wUninstallCmd, const wchar_t* wIconPath, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_RegisterUninstallerA(const char* utf8AppId, const char* utf8DisplayName, const char* utf8Version, const char* utf8Publisher, const char* utf8InstallDir, const char* utf8UninstallCmd, const char* utf8IconPath, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_UnregisterAppW(const wchar_t* wAppId, int machineScope);
AVIS_REG_API int      AVIS_CALL AvisReg_UnregisterAppA(const char* utf8AppId, int machineScope);

AVIS_REG_API int      AVIS_CALL AvisReg_CreateShortcutW(const wchar_t* wLnkPath, const wchar_t* wTargetExe, const wchar_t* wArgs, const wchar_t* wWorkDir, const wchar_t* wIconPath, const wchar_t* wDesc);
AVIS_REG_API int      AVIS_CALL AvisReg_CreateShortcutA(const char* utf8LnkPath, const char* utf8TargetExe, const char* utf8Args, const char* utf8WorkDir, const char* utf8IconPath, const char* utf8Desc);

#ifdef __cplusplus
}
#endif

#endif // AVIS_REG_H
