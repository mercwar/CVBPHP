#ifndef AVIS_REG_EXPORTS
#define AVIS_REG_EXPORTS
#endif
#include "avis_reg.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

HKEY Reg_ResolveRoot(uint64_t hRootKey) {
    uint32_t low = (uint32_t)(hRootKey & 0xFFFFFFFFULL);
    switch (low) {
        case 0x80000000U: return HKEY_CLASSES_ROOT;
        case 0x80000001U: return HKEY_CURRENT_USER;
        case 0x80000002U: return HKEY_LOCAL_MACHINE;
        case 0x80000003U: return HKEY_USERS;
        default:          return (HKEY)(uintptr_t)hRootKey;
    }
}

wchar_t* Reg_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Reg_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

static int WriteStrTypedW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wData, DWORD regType) {
    if (!wSubKey || !wSubKey[0]) return 0;
    HKEY hKey = NULL;
    if (RegCreateKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, NULL, REG_OPTION_NON_VOLATILE, KEY_SET_VALUE, NULL, &hKey, NULL) != ERROR_SUCCESS) {
        return 0;
    }
    const wchar_t* val = wData ? wData : L"";
    DWORD cbData = (DWORD)((lstrlenW(val) + 1) * sizeof(wchar_t));
    LSTATUS st = RegSetValueExW(hKey, (wValueName && wValueName[0]) ? wValueName : NULL, 0, regType, (const BYTE*)val, cbData);
    RegCloseKey(hKey);
    return (st == ERROR_SUCCESS) ? 1 : 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_WriteStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wData) {
    return WriteStrTypedW(hRootKey, wSubKey, wValueName, wData, REG_SZ);
}

AVIS_REG_API int AVIS_CALL AvisReg_WriteExpandStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wData) {
    return WriteStrTypedW(hRootKey, wSubKey, wValueName, wData, REG_EXPAND_SZ);
}

AVIS_REG_API int AVIS_CALL AvisReg_WriteStrA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, const char* utf8Data) {
    wchar_t* wSub  = Reg_ToWide(utf8SubKey);
    wchar_t* wName = (utf8ValueName && utf8ValueName[0]) ? Reg_ToWide(utf8ValueName) : NULL;
    wchar_t* wData = Reg_ToWide(utf8Data ? utf8Data : "");
    int ok = AvisReg_WriteStrW(hRootKey, wSub, wName, wData);
    Reg_Free(wData); Reg_Free(wName); Reg_Free(wSub);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_WriteDwordW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, uint32_t dwData) {
    if (!wSubKey || !wSubKey[0]) return 0;
    HKEY hKey = NULL;
    if (RegCreateKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, NULL, REG_OPTION_NON_VOLATILE, KEY_SET_VALUE, NULL, &hKey, NULL) != ERROR_SUCCESS) {
        return 0;
    }
    DWORD val = (DWORD)dwData;
    LSTATUS st = RegSetValueExW(hKey, (wValueName && wValueName[0]) ? wValueName : NULL, 0, REG_DWORD, (const BYTE*)&val, sizeof(DWORD));
    RegCloseKey(hKey);
    return (st == ERROR_SUCCESS) ? 1 : 0;
}

AVIS_REG_API int AVIS_CALL AvisReg_WriteDwordA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, uint32_t dwData) {
    wchar_t* wSub  = Reg_ToWide(utf8SubKey);
    wchar_t* wName = (utf8ValueName && utf8ValueName[0]) ? Reg_ToWide(utf8ValueName) : NULL;
    int ok = AvisReg_WriteDwordW(hRootKey, wSub, wName, dwData);
    Reg_Free(wName); Reg_Free(wSub);
    return ok;
}

AVIS_REG_API int AVIS_CALL AvisReg_ReadStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!wSubKey || !wSubKey[0]) return 0;

    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_QUERY_VALUE, &hKey) != ERROR_SUCCESS) return 0;

    DWORD type = 0;
    DWORD cbData = (DWORD)((maxChars - 1) * sizeof(wchar_t));
    LSTATUS st = RegQueryValueExW(hKey, (wValueName && wValueName[0]) ? wValueName : NULL, NULL, &type, (BYTE*)outBuf, &cbData);
    RegCloseKey(hKey);

    if (st != ERROR_SUCCESS || (type != REG_SZ && type != REG_EXPAND_SZ)) {
        outBuf[0] = L'\0';
        return 0;
    }
    outBuf[maxChars - 1] = L'\0';
    return lstrlenW(outBuf);
}

AVIS_REG_API int AVIS_CALL AvisReg_ReadStrA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';

    wchar_t* wSub  = Reg_ToWide(utf8SubKey);
    wchar_t* wName = (utf8ValueName && utf8ValueName[0]) ? Reg_ToWide(utf8ValueName) : NULL;
    wchar_t* wOut  = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));

    int len = 0;
    if (wSub && wOut && AvisReg_ReadStrW(hRootKey, wSub, wName, wOut, maxBytes) > 0) {
        int written = WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outUtf8Buf, maxBytes, NULL, NULL);
        if (written > 0) len = written - 1;
    }
    Reg_Free(wOut); Reg_Free(wName); Reg_Free(wSub);
    return len;
}

AVIS_REG_API uint32_t AVIS_CALL AvisReg_ReadDwordW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, uint32_t defaultVal) {
    if (!wSubKey || !wSubKey[0]) return defaultVal;
    HKEY hKey = NULL;
    if (RegOpenKeyExW(Reg_ResolveRoot(hRootKey), wSubKey, 0, KEY_QUERY_VALUE, &hKey) != ERROR_SUCCESS) return defaultVal;

    DWORD type = 0, val = 0, cbData = sizeof(DWORD);
    LSTATUS st = RegQueryValueExW(hKey, (wValueName && wValueName[0]) ? wValueName : NULL, NULL, &type, (BYTE*)&val, &cbData);
    RegCloseKey(hKey);
    return (st == ERROR_SUCCESS && type == REG_DWORD) ? (uint32_t)val : defaultVal;
}

AVIS_REG_API uint32_t AVIS_CALL AvisReg_ReadDwordA(uint64_t hRootKey, const char* utf8SubKey, const char* utf8ValueName, uint32_t defaultVal) {
    wchar_t* wSub  = Reg_ToWide(utf8SubKey);
    wchar_t* wName = (utf8ValueName && utf8ValueName[0]) ? Reg_ToWide(utf8ValueName) : NULL;
    uint32_t res = AvisReg_ReadDwordW(hRootKey, wSub, wName, defaultVal);
    Reg_Free(wName); Reg_Free(wSub);
    return res;
}
