#ifndef AVIS_INI_EXPORTS
#define AVIS_INI_EXPORTS
#endif
#include "avis_ini.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

static void ResolveFullPathW(const wchar_t* wIn, wchar_t* wOut, DWORD maxChars) {
    if (!wIn || !wOut || maxChars == 0) return;
    if (GetFullPathNameW(wIn, maxChars, wOut, NULL) == 0) {
        lstrcpynW(wOut, wIn, (int)maxChars);
    }
}

static wchar_t* Utf8ToWideHeap(const char* utf8) {
    if (!utf8) return NULL;
    int needed = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (needed <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)needed * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, needed);
    return w;
}

static void FreeHeap(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

static void FormatIntW(int32_t val, wchar_t* outBuf) {
    wchar_t tmp[24];
    int ti = 0, oi = 0;
    uint32_t u = (val < 0) ? (uint32_t)(-(int64_t)val) : (uint32_t)val;
    if (val < 0) outBuf[oi++] = L'-';
    if (u == 0) tmp[ti++] = L'0';
    while (u > 0) { tmp[ti++] = (wchar_t)(L'0' + (u % 10)); u /= 10; }
    while (ti > 0) outBuf[oi++] = tmp[--ti];
    outBuf[oi] = L'\0';
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}

// --- Wide (UTF-16LE) Read / Write ---

AVIS_INI_API int AVIS_CALL AvisIni_ReadStrW(const wchar_t* wFilePath, const wchar_t* wSection, const wchar_t* wKey, const wchar_t* wDefault, wchar_t* outBuf, int maxChars) {
    if (!wFilePath || !wSection || !wKey || !outBuf || maxChars <= 0) return 0;
    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);
    return (int)GetPrivateProfileStringW(wSection, wKey, wDefault ? wDefault : L"", outBuf, (DWORD)maxChars, fullPath);
}

AVIS_INI_API int32_t AVIS_CALL AvisIni_ReadIntW(const wchar_t* wFilePath, const wchar_t* wSection, const wchar_t* wKey, int32_t defaultVal) {
    if (!wFilePath || !wSection || !wKey) return defaultVal;
    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);
    return (int32_t)GetPrivateProfileIntW(wSection, wKey, defaultVal, fullPath);
}

AVIS_INI_API int AVIS_CALL AvisIni_WriteStrW(const wchar_t* wFilePath, const wchar_t* wSection, const wchar_t* wKey, const wchar_t* wValue) {
    if (!wFilePath || !wSection || !wKey) return 0;
    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);
    return WritePrivateProfileStringW(wSection, wKey, wValue ? wValue : L"", fullPath) ? 1 : 0;
}

AVIS_INI_API int AVIS_CALL AvisIni_WriteIntW(const wchar_t* wFilePath, const wchar_t* wSection, const wchar_t* wKey, int32_t value) {
    wchar_t numBuf[24] = {0};
    FormatIntW(value, numBuf);
    return AvisIni_WriteStrW(wFilePath, wSection, wKey, numBuf);
}

// --- UTF-8 Read / Write ---

AVIS_INI_API int AVIS_CALL AvisIni_ReadStrA(const char* filePath, const char* section, const char* key, const char* defVal, char* outBuf, int maxBytes) {
    if (!filePath || !section || !key || !outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';

    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wKey  = Utf8ToWideHeap(key);
    wchar_t* wDef  = Utf8ToWideHeap(defVal ? defVal : "");
    wchar_t* wOut  = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));

    int len = 0;
    if (wPath && wSec && wKey && wOut) {
        AvisIni_ReadStrW(wPath, wSec, wKey, wDef, wOut, maxBytes);
        int written = WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outBuf, maxBytes, NULL, NULL);
        len = (written > 0) ? (written - 1) : 0;
    }

    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wKey); FreeHeap(wDef); FreeHeap(wOut);
    return len;
}

AVIS_INI_API int32_t AVIS_CALL AvisIni_ReadIntA(const char* filePath, const char* section, const char* key, int32_t defaultVal) {
    if (!filePath || !section || !key) return defaultVal;
    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wKey  = Utf8ToWideHeap(key);
    int32_t res = (wPath && wSec && wKey) ? AvisIni_ReadIntW(wPath, wSec, wKey, defaultVal) : defaultVal;
    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wKey);
    return res;
}

AVIS_INI_API int AVIS_CALL AvisIni_WriteStrA(const char* filePath, const char* section, const char* key, const char* value) {
    if (!filePath || !section || !key) return 0;
    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wKey  = Utf8ToWideHeap(key);
    wchar_t* wVal  = Utf8ToWideHeap(value ? value : "");
    int ok = (wPath && wSec && wKey) ? AvisIni_WriteStrW(wPath, wSec, wKey, wVal) : 0;
    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wKey); FreeHeap(wVal);
    return ok;
}

AVIS_INI_API int AVIS_CALL AvisIni_WriteIntA(const char* filePath, const char* section, const char* key, int32_t value) {
    if (!filePath || !section || !key) return 0;
    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wKey  = Utf8ToWideHeap(key);
    int ok = (wPath && wSec && wKey) ? AvisIni_WriteIntW(wPath, wSec, wKey, value) : 0;
    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wKey);
    return ok;
}

// --- Delete Keys & Sections ---

AVIS_INI_API int AVIS_CALL AvisIni_DeleteKeyW(const wchar_t* wFilePath, const wchar_t* wSection, const wchar_t* wKey) {
    if (!wFilePath || !wSection || !wKey) return 0;
    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);
    return WritePrivateProfileStringW(wSection, wKey, NULL, fullPath) ? 1 : 0;
}

AVIS_INI_API int AVIS_CALL AvisIni_DeleteKeyA(const char* filePath, const char* section, const char* key) {
    if (!filePath || !section || !key) return 0;
    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wKey  = Utf8ToWideHeap(key);
    int ok = (wPath && wSec && wKey) ? AvisIni_DeleteKeyW(wPath, wSec, wKey) : 0;
    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wKey);
    return ok;
}

AVIS_INI_API int AVIS_CALL AvisIni_DeleteSectionW(const wchar_t* wFilePath, const wchar_t* wSection) {
    if (!wFilePath || !wSection) return 0;
    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);
    return WritePrivateProfileStringW(wSection, NULL, NULL, fullPath) ? 1 : 0;
}

AVIS_INI_API int AVIS_CALL AvisIni_DeleteSectionA(const char* filePath, const char* section) {
    if (!filePath || !section) return 0;
    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    int ok = (wPath && wSec) ? AvisIni_DeleteSectionW(wPath, wSec) : 0;
    FreeHeap(wPath); FreeHeap(wSec);
    return ok;
}

// --- Enumerate Sections & Keys ---

AVIS_INI_API int AVIS_CALL AvisIni_ListSectionsW(const wchar_t* wFilePath, wchar_t* outBuf, int maxChars) {
    if (!wFilePath || !outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';

    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);

    DWORD chars = GetPrivateProfileSectionNamesW(outBuf, (DWORD)maxChars, fullPath);
    if (chars == 0) return 0;

    int count = 1;
    for (DWORD i = 0; i < chars; i++) {
        if (outBuf[i] == L'\0') {
            if (i + 1 < chars && outBuf[i + 1] != L'\0') {
                outBuf[i] = L'\n';
                count++;
            }
        }
    }
    return count;
}

AVIS_INI_API int AVIS_CALL AvisIni_ListSectionsA(const char* filePath, char* outBuf, int maxBytes) {
    if (!filePath || !outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';

    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wOut  = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    int count = 0;
    if (wPath && wOut) {
        count = AvisIni_ListSectionsW(wPath, wOut, maxBytes);
        if (count > 0) WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outBuf, maxBytes, NULL, NULL);
    }
    FreeHeap(wPath); FreeHeap(wOut);
    return count;
}

AVIS_INI_API int AVIS_CALL AvisIni_ListSectionKeysW(const wchar_t* wFilePath, const wchar_t* wSection, wchar_t* outBuf, int maxChars) {
    if (!wFilePath || !wSection || !outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';

    wchar_t fullPath[MAX_PATH] = {0};
    ResolveFullPathW(wFilePath, fullPath, MAX_PATH);

    DWORD chars = GetPrivateProfileSectionW(wSection, outBuf, (DWORD)maxChars, fullPath);
    if (chars == 0) return 0;

    int count = 1;
    for (DWORD i = 0; i < chars; i++) {
        if (outBuf[i] == L'\0') {
            if (i + 1 < chars && outBuf[i + 1] != L'\0') {
                outBuf[i] = L'\n';
                count++;
            }
        }
    }
    return count;
}

AVIS_INI_API int AVIS_CALL AvisIni_ListSectionKeysA(const char* filePath, const char* section, char* outBuf, int maxBytes) {
    if (!filePath || !section || !outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';

    wchar_t* wPath = Utf8ToWideHeap(filePath);
    wchar_t* wSec  = Utf8ToWideHeap(section);
    wchar_t* wOut  = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    int count = 0;
    if (wPath && wSec && wOut) {
        count = AvisIni_ListSectionKeysW(wPath, wSec, wOut, maxBytes);
        if (count > 0) WideCharToMultiByte(CP_UTF8, 0, wOut, -1, outBuf, maxBytes, NULL, NULL);
    }
    FreeHeap(wPath); FreeHeap(wSec); FreeHeap(wOut);
    return count;
}

