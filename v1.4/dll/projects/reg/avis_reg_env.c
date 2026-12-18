#ifndef AVIS_REG_EXPORTS
#define AVIS_REG_EXPORTS
#endif
#include "avis_reg.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

wchar_t* Reg_ToWide(const char* utf8);
void     Reg_Free(void* p);

static const wchar_t* kMachineEnvKey = L"SYSTEM\\CurrentControlSet\\Control\\Session Manager\\Environment";

static void BroadcastEnvChange(void) {
    SendMessageTimeoutW(HWND_BROADCAST, WM_SETTINGCHANGE, 0, (LPARAM)L"Environment", SMTO_ABORTIFHUNG, 500, NULL);
}

AVIS_REG_API int AVIS_CALL AvisReg_SetEnvW(const wchar_t* wVarName, const wchar_t* wValue, int scopeMode) {
    if (!wVarName || !wVarName[0]) return 0;
    int hasVal = (wValue && wValue[0]);
    SetEnvironmentVariableW(wVarName, hasVal ? wValue : NULL);

    if (scopeMode == 1) {
        int ok = hasVal
            ? AvisReg_WriteExpandStrW(AVIS_HKEY_CURRENT_USER, L"Environment", wVarName, wValue)
            : AvisReg_DeleteValueW(AVIS_HKEY_CURRENT_USER, L"Environment", wVarName);
        BroadcastEnvChange();
        return ok;
    }
    if (scopeMode == 2) {
        int ok = hasVal
            ? AvisReg_WriteExpandStrW(AVIS_HKEY_LOCAL_MACHINE, kMachineEnvKey, wVarName, wValue)
            : AvisReg_DeleteValueW(AVIS_HKEY_LOCAL_MACHINE, kMachineEnvKey, wVarName);
        BroadcastEnvChange();
        return ok;
    }
    return 1;
}

AVIS_REG_API int AVIS_CALL AvisReg_SetEnvA(const char* utf8VarName, const char* utf8Value, int scopeMode) {
    wchar_t* wVar = Reg_ToWide(utf8VarName);
    wchar_t* wVal = (utf8Value && utf8Value[0]) ? Reg_ToWide(utf8Value) : NULL;
    int ok = AvisReg_SetEnvW(wVar, wVal, scopeMode);
    Reg_Free(wVal); Reg_Free(wVar);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_GetEnvW(const wchar_t* wVarName, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!wVarName || !wVarName[0]) return 0;

    DWORD n = GetEnvironmentVariableW(wVarName, outBuf, (DWORD)maxChars);
    if (n > 0 && n < (DWORD)maxChars) return (int)n;

    if (AvisReg_ReadStrW(AVIS_HKEY_CURRENT_USER, L"Environment", wVarName, outBuf, maxChars) > 0) {
        return lstrlenW(outBuf);
    }
    return AvisReg_ReadStrW(AVIS_HKEY_LOCAL_MACHINE, kMachineEnvKey, wVarName, outBuf, maxChars);
}

AVIS_REG_API int AVIS_CALL AvisReg_GetEnvA(const char* utf8VarName, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';

    wchar_t* wVar = Reg_ToWide(utf8VarName);
    wchar_t* wOut = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    int len = 0;
    if (wVar && wOut && AvisReg_GetEnvW(wVar, wOut, maxBytes) > 0) {
        int written = WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outUtf8Buf, maxBytes, NULL, NULL);
        if (written > 0) len = written - 1;
    }
    Reg_Free(wOut); Reg_Free(wVar);
    return len;
}

static int PathContainsEntryW(const wchar_t* pathList, const wchar_t* dirEntry) {
    if (!pathList || !dirEntry || !dirEntry[0]) return 0;
    int targetLen = lstrlenW(dirEntry);
    while (targetLen > 0 && (dirEntry[targetLen - 1] == L'\\' || dirEntry[targetLen - 1] == L'/')) targetLen--;

    const wchar_t* p = pathList;
    while (*p) {
        while (*p == L';' || *p == L' ') p++;
        if (!*p) break;
        const wchar_t* end = p;
        while (*end && *end != L';') end++;

        int segLen = (int)(end - p);
        while (segLen > 0 && (p[segLen - 1] == L' ' || p[segLen - 1] == L'\\' || p[segLen - 1] == L'/')) segLen--;

        if (segLen == targetLen && CompareStringW(LOCALE_INVARIANT, NORM_IGNORECASE, p, segLen, dirEntry, targetLen) == CSTR_EQUAL) {
            return 1;
        }
        p = (*end == L';') ? (end + 1) : end;
    }
    return 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_AddToPathW(const wchar_t* wDirPath, int machineScope) {
    if (!wDirPath || !wDirPath[0]) return 0;
    uint64_t root = machineScope ? AVIS_HKEY_LOCAL_MACHINE : AVIS_HKEY_CURRENT_USER;
    const wchar_t* sub = machineScope ? kMachineEnvKey : L"Environment";

    wchar_t* curPath = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, 32768 * sizeof(wchar_t));
    if (!curPath) return 0;

    AvisReg_ReadStrW(root, sub, L"Path", curPath, 32768);
    if (PathContainsEntryW(curPath, wDirPath)) {
        Reg_Free(curPath);
        return 1;
    }

    int curLen = lstrlenW(curPath);
    if (curLen > 0 && curPath[curLen - 1] != L';') lstrcatW(curPath, L";");
    lstrcatW(curPath, wDirPath);

    int ok = AvisReg_WriteExpandStrW(root, sub, L"Path", curPath);
    Reg_Free(curPath);
    if (ok) BroadcastEnvChange();
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_AddToPathA(const char* utf8DirPath, int machineScope) {
    wchar_t* wDir = Reg_ToWide(utf8DirPath);
    int ok = AvisReg_AddToPathW(wDir, machineScope);
    Reg_Free(wDir);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RemoveFromPathW(const wchar_t* wDirPath, int machineScope) {
    if (!wDirPath || !wDirPath[0]) return 0;
    uint64_t root = machineScope ? AVIS_HKEY_LOCAL_MACHINE : AVIS_HKEY_CURRENT_USER;
    const wchar_t* sub = machineScope ? kMachineEnvKey : L"Environment";

    wchar_t* curPath = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, 32768 * sizeof(wchar_t));
    wchar_t* newPath = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, 32768 * sizeof(wchar_t));
    if (!curPath || !newPath) {
        Reg_Free(curPath); Reg_Free(newPath);
        return 0;
    }

    AvisReg_ReadStrW(root, sub, L"Path", curPath, 32768);
    int targetLen = lstrlenW(wDirPath);
    while (targetLen > 0 && (wDirPath[targetLen - 1] == L'\\' || wDirPath[targetLen - 1] == L'/')) targetLen--;

    const wchar_t* p = curPath;
    int first = 1;
    while (*p) {
        while (*p == L';') p++;
        if (!*p) break;
        const wchar_t* end = p;
        while (*end && *end != L';') end++;

        int rawLen = (int)(end - p);
        int cmpLen = rawLen;
        while (cmpLen > 0 && (p[cmpLen - 1] == L' ' || p[cmpLen - 1] == L'\\' || p[cmpLen - 1] == L'/')) cmpLen--;

        if (!(cmpLen == targetLen && CompareStringW(LOCALE_INVARIANT, NORM_IGNORECASE, p, cmpLen, wDirPath, targetLen) == CSTR_EQUAL)) {
            if (!first) lstrcatW(newPath, L";");
            int curOut = lstrlenW(newPath);
            if (curOut + rawLen < 32760) {
                CopyMemory(newPath + curOut, p, (size_t)rawLen * sizeof(wchar_t));
                newPath[curOut + rawLen] = L'\0';
                first = 0;
            }
        }
        p = (*end == L';') ? (end + 1) : end;
    }

    int ok = AvisReg_WriteExpandStrW(root, sub, L"Path", newPath);
    Reg_Free(curPath); Reg_Free(newPath);
    if (ok) BroadcastEnvChange();
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_RemoveFromPathA(const char* utf8DirPath, int machineScope) {
    wchar_t* wDir = Reg_ToWide(utf8DirPath);
    int ok = AvisReg_RemoveFromPathW(wDir, machineScope);
    Reg_Free(wDir);
    return ok;
}
