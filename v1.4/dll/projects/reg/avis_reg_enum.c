#ifndef AVIS_REG_EXPORTS
#define AVIS_REG_EXPORTS
#endif
#include "avis_reg.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

HKEY     Reg_ResolveRoot(uint64_t hRootKey);
wchar_t* Reg_ToWide(const char* utf8);
void     Reg_Free(void* p);

AVIS_REG_API int AVIS_CALL AvisReg_KeyExistsW(uint64_t hRootKey, const wchar_t* wSubKey) {
    if (!wSubKey || !wSubKey[0]) return 0;
    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_QUERY_VALUE, &hKey) == ERROR_SUCCESS) {
        RegCloseKey(hKey);
        return 1;
    }
    return 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_KeyExistsA(uint64_t hRootKey, const char* utf8SubKey) {
    wchar_t* wSub = Reg_ToWide(utf8SubKey);
    int ok = AvisReg_KeyExistsW(hRootKey, wSub);
    Reg_Free(wSub);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_DeleteValueW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName) {
    if (!wSubKey || !wSubKey[0]) return 0;
    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_SET_VALUE, &hKey) != ERROR_SUCCESS) return 0;
    LSTATUS st = RegDeleteValueW(hKey, (wValueName && wValueName[0]) ? wValueName : NULL);
    RegCloseKey(hKey);
    return (st == ERROR_SUCCESS || st == ERROR_FILE_NOT_FOUND) ? 1 : 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_DeleteValueA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName) {
    wchar_t* wSub  = Reg_ToWide(utf8SubKey);
    wchar_t* wName = (utf8ValueName && utf8ValueName[0]) ? Reg_ToWide(utf8ValueName) : NULL;
    int ok = AvisReg_DeleteValueW(hRootKey, wSub, wName);
    Reg_Free(wName); Reg_Free(wSub);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_DeleteKeyW(uint64_t hRootKey, const wchar_t* wSubKey) {
    if (!wSubKey || !wSubKey[0]) return 0;
    LSTATUS st = RegDeleteTreeW(Reg_ResolveRoot(hRootKey), wSubKey);
    return (st == ERROR_SUCCESS || st == ERROR_FILE_NOT_FOUND) ? 1 : 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_DeleteKeyA(uint64_t hRootKey, const char* utf8SubKey) {
    wchar_t* wSub = Reg_ToWide(utf8SubKey);
    int ok = AvisReg_DeleteKeyW(hRootKey, wSub);
    Reg_Free(wSub);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_ListSubKeysW(uint64_t hRootKey, const wchar_t* wSubKey, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!wSubKey) return 0;

    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_ENUMERATE_SUB_KEYS, &hKey) != ERROR_SUCCESS) return 0;

    int w = 0, count = 0;
    wchar_t name[256];
    for (DWORD idx = 0; ; idx++) {
        DWORD nameLen = 256;
        if (RegEnumKeyExW(hKey, idx, name, &nameLen, NULL, NULL, NULL, NULL) != ERROR_SUCCESS) break;
        if (count > 0 && w + 1 < maxChars) outBuf[w++] = L'\n';
        for (DWORD i = 0; i < nameLen && w + 1 < maxChars; i++) outBuf[w++] = name[i];
        count++;
    }
    outBuf[w] = L'\0';
    RegCloseKey(hKey);
    return count;
}

AVIS_REG_API int AVIS_CALL AvisReg_ListSubKeysA(uint64_t hRootKey, const char* utf8SubKey, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';

    wchar_t* wSub = Reg_ToWide(utf8SubKey ? utf8SubKey : "");
    wchar_t* wOut = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    int count = 0;
    if (wSub && wOut) {
        count = AvisReg_ListSubKeysW(hRootKey, wSub, wOut, maxBytes);
        if (count > 0) WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outUtf8Buf, maxBytes, NULL, NULL);
    }
    Reg_Free(wOut); Reg_Free(wSub);
    return count;
}

AVIS_REG_API int AVIS_CALL AvisReg_ListValuesW(uint64_t hRootKey, const wchar_t* wSubKey, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!wSubKey || !wSubKey[0]) return 0;

    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_QUERY_VALUE, &hKey) != ERROR_SUCCESS) return 0;

    int w = 0, count = 0;
    wchar_t name[256];
    for (DWORD idx = 0; ; idx++) {
        DWORD nameLen = 256;
        if (RegEnumValueW(hKey, idx, name, &nameLen, NULL, NULL, NULL, NULL) != ERROR_SUCCESS) break;
        if (count > 0 && w + 1 < maxChars) outBuf[w++] = L'\n';
        for (DWORD i = 0; i < nameLen && w + 1 < maxChars; i++) outBuf[w++] = name[i];
        count++;
    }
    outBuf[w] = L'\0';
    RegCloseKey(hKey);
    return count;
}

AVIS_REG_API int AVIS_CALL AvisReg_ListValuesA(uint64_t hRootKey, const char* utf8SubKey, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';

    wchar_t* wSub = Reg_ToWide(utf8SubKey);
    wchar_t* wOut = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    int count = 0;
    if (wSub && wOut) {
        count = AvisReg_ListValuesW(hRootKey, wSub, wOut, maxBytes);
        if (count > 0) WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outUtf8Buf, maxBytes, NULL, NULL);
    }
    Reg_Free(wOut); Reg_Free(wSub);
    return count;
}
