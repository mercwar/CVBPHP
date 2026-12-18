#ifndef AVIS_ZIP_EXPORTS
#define AVIS_ZIP_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_zip.h"

typedef const char* (__cdecl *PFN_zlibVersion)(void);
typedef unsigned long (__cdecl *PFN_compressBound)(unsigned long sourceLen);
typedef int (__cdecl *PFN_compress2)(unsigned char* dest, unsigned long* destLen, const unsigned char* source, unsigned long sourceLen, int level);
typedef int (__cdecl *PFN_uncompress)(unsigned char* dest, unsigned long* destLen, const unsigned char* source, unsigned long sourceLen);
typedef void* (__cdecl *PFN_gzopen)(const char* path, const char* mode);
typedef void* (__cdecl *PFN_gzopen_w)(const wchar_t* path, const char* mode);
typedef int (__cdecl *PFN_gzread)(void* file, void* buf, unsigned int len);
typedef int (__cdecl *PFN_gzwrite)(void* file, const void* buf, unsigned int len);
typedef int (__cdecl *PFN_gzclose)(void* file);

static HMODULE           g_hSelf          = NULL;
static HMODULE           g_hZlib          = NULL;
static int               g_zlibChecked    = 0;
static PFN_zlibVersion   pfn_zlibVersion  = NULL;
static PFN_compressBound pfn_compressBound = NULL;
static PFN_compress2     pfn_compress2    = NULL;
static PFN_uncompress    pfn_uncompress   = NULL;
static PFN_gzopen        pfn_gzopen       = NULL;
static PFN_gzopen_w      pfn_gzopen_w     = NULL;
static PFN_gzread        pfn_gzread       = NULL;
static PFN_gzwrite       pfn_gzwrite      = NULL;
static PFN_gzclose       pfn_gzclose      = NULL;

wchar_t* Zip_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Zip_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

int Zip_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

static HMODULE TryLoadSiblingZlib(const wchar_t* dllName) {
    HMODULE h = GetModuleHandleW(dllName);
    if (h) return h;

    if (g_hSelf) {
        wchar_t path[MAX_PATH] = {0};
        DWORD n = GetModuleFileNameW(g_hSelf, path, MAX_PATH);
        if (n > 0 && n < MAX_PATH) {
            int lastSlash = -1;
            for (int i = 0; path[i]; i++) {
                if (path[i] == L'\\' || path[i] == L'/') lastSlash = i;
            }
            if (lastSlash >= 0 && lastSlash + lstrlenW(dllName) + 2 < MAX_PATH) {
                lstrcpyW(path + lastSlash + 1, dllName);
                h = LoadLibraryW(path);
                if (h) return h;
            }
        }
    }
    return LoadLibraryW(dllName);
}

static int EnsureZlibLoaded(void) {
    if (g_zlibChecked) return (pfn_compress2 != NULL && pfn_uncompress != NULL) ? 1 : 0;
    g_zlibChecked = 1;

    const wchar_t* names[] = { L"zlib1.dll", L"zlibwapi.dll", L"zlib.dll" };
    for (int i = 0; i < 3; i++) {
        g_hZlib = TryLoadSiblingZlib(names[i]);
        if (g_hZlib) {
            pfn_compress2   = (PFN_compress2)GetProcAddress(g_hZlib, "compress2");
            pfn_uncompress  = (PFN_uncompress)GetProcAddress(g_hZlib, "uncompress");
            if (pfn_compress2 && pfn_uncompress) {
                pfn_zlibVersion   = (PFN_zlibVersion)GetProcAddress(g_hZlib, "zlibVersion");
                pfn_compressBound = (PFN_compressBound)GetProcAddress(g_hZlib, "compressBound");
                pfn_gzopen        = (PFN_gzopen)GetProcAddress(g_hZlib, "gzopen");
                pfn_gzopen_w      = (PFN_gzopen_w)GetProcAddress(g_hZlib, "gzopen_w");
                pfn_gzread        = (PFN_gzread)GetProcAddress(g_hZlib, "gzread");
                pfn_gzwrite       = (PFN_gzwrite)GetProcAddress(g_hZlib, "gzwrite");
                pfn_gzclose       = (PFN_gzclose)GetProcAddress(g_hZlib, "gzclose");
                return 1;
            }
            FreeLibrary(g_hZlib);
            g_hZlib = NULL;
        }
    }
    return 0;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_HasZlib(void) {
    return EnsureZlibLoaded();
}

AVIS_ZIP_API int AVIS_CALL AvisZip_ZlibVersionA(char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!EnsureZlibLoaded() || !pfn_zlibVersion) return 0;
    const char* ver = pfn_zlibVersion();
    if (!ver) return 0;
    lstrcpynA(outBuf, ver, maxBytes);
    return lstrlenA(outBuf);
}

AVIS_ZIP_API uint32_t AVIS_CALL AvisZip_CompressBound(uint32_t srcLen) {
    if (EnsureZlibLoaded() && pfn_compressBound) {
        return (uint32_t)pfn_compressBound((unsigned long)srcLen);
    }
    return srcLen + (srcLen >> 12) + (srcLen >> 14) + (srcLen >> 25) + 16;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_CompressBuffer(const void* srcBuf, uint32_t srcLen, void* dstBuf, uint32_t* inOutDstLen, int level) {
    if (!srcBuf || !dstBuf || !inOutDstLen || *inOutDstLen == 0) return 0;
    if (!EnsureZlibLoaded()) return 0;

    int lvl = (level < 0 || level > 9) ? 6 : level;
    unsigned long outLen = (unsigned long)(*inOutDstLen);
    int rc = pfn_compress2((unsigned char*)dstBuf, &outLen, (const unsigned char*)srcBuf, (unsigned long)srcLen, lvl);
    if (rc != 0) return 0;
    *inOutDstLen = (uint32_t)outLen;
    return 1;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_DecompressBuffer(const void* srcBuf, uint32_t srcLen, void* dstBuf, uint32_t* inOutDstLen) {
    if (!srcBuf || !dstBuf || !inOutDstLen || *inOutDstLen == 0) return 0;
    if (!EnsureZlibLoaded()) return 0;

    unsigned long outLen = (unsigned long)(*inOutDstLen);
    int rc = pfn_uncompress((unsigned char*)dstBuf, &outLen, (const unsigned char*)srcBuf, (unsigned long)srcLen);
    if (rc != 0) return 0;
    *inOutDstLen = (uint32_t)outLen;
    return 1;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_GzipFileW(const wchar_t* wSrcFile, const wchar_t* wOutGzFile, int level) {
    if (!wSrcFile || !wSrcFile[0] || !wOutGzFile || !wOutGzFile[0]) return 0;
    if (!EnsureZlibLoaded() || !pfn_gzwrite || !pfn_gzclose || (!pfn_gzopen_w && !pfn_gzopen)) return 0;

    HANDLE hIn = CreateFileW(wSrcFile, GENERIC_READ, FILE_SHARE_READ, NULL, OPEN_EXISTING, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hIn == INVALID_HANDLE_VALUE) return 0;

    int lvl = (level < 1 || level > 9) ? 6 : level;
    char mode[8] = { 'w', 'b', (char)('0' + lvl), '\0' };

    void* gz = NULL;
    if (pfn_gzopen_w) {
        gz = pfn_gzopen_w(wOutGzFile, mode);
    } else {
        char aOut[MAX_PATH] = {0};
        WideCharToMultiByte(CP_ACP, 0, wOutGzFile, -1, aOut, MAX_PATH, NULL, NULL);
        gz = pfn_gzopen(aOut, mode);
    }
    if (!gz) {
        CloseHandle(hIn);
        return 0;
    }

    BYTE buf[32768];
    DWORD bytesRead = 0;
    int ok = 1;
    while (ReadFile(hIn, buf, sizeof(buf), &bytesRead, NULL) && bytesRead > 0) {
        if (pfn_gzwrite(gz, buf, (unsigned int)bytesRead) <= 0) {
            ok = 0;
            break;
        }
    }

    pfn_gzclose(gz);
    CloseHandle(hIn);
    return ok;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_GzipFileA(const char* utf8SrcFile, const char* utf8OutGzFile, int level) {
    wchar_t* wSrc = Zip_ToWide(utf8SrcFile);
    wchar_t* wOut = Zip_ToWide(utf8OutGzFile);
    int ok = AvisZip_GzipFileW(wSrc, wOut, level);
    Zip_Free(wOut);
    Zip_Free(wSrc);
    return ok;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_GunzipFileW(const wchar_t* wGzFile, const wchar_t* wOutFile) {
    if (!wGzFile || !wGzFile[0] || !wOutFile || !wOutFile[0]) return 0;
    if (!EnsureZlibLoaded() || !pfn_gzread || !pfn_gzclose || (!pfn_gzopen_w && !pfn_gzopen)) return 0;

    void* gz = NULL;
    if (pfn_gzopen_w) {
        gz = pfn_gzopen_w(wGzFile, "rb");
    } else {
        char aIn[MAX_PATH] = {0};
        WideCharToMultiByte(CP_ACP, 0, wGzFile, -1, aIn, MAX_PATH, NULL, NULL);
        gz = pfn_gzopen(aIn, "rb");
    }
    if (!gz) return 0;

    HANDLE hOut = CreateFileW(wOutFile, GENERIC_WRITE, 0, NULL, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hOut == INVALID_HANDLE_VALUE) {
        pfn_gzclose(gz);
        return 0;
    }

    BYTE buf[32768];
    int n = 0;
    int ok = 1;
    while ((n = pfn_gzread(gz, buf, sizeof(buf))) > 0) {
        DWORD written = 0;
        if (!WriteFile(hOut, buf, (DWORD)n, &written, NULL) || written != (DWORD)n) {
            ok = 0;
            break;
        }
    }
    if (n < 0) ok = 0;

    CloseHandle(hOut);
    pfn_gzclose(gz);
    return ok;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_GunzipFileA(const char* utf8GzFile, const char* utf8OutFile) {
    wchar_t* wGz  = Zip_ToWide(utf8GzFile);
    wchar_t* wOut = Zip_ToWide(utf8OutFile);
    int ok = AvisZip_GunzipFileW(wGz, wOut);
    Zip_Free(wOut);
    Zip_Free(wGz);
    return ok;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        g_hSelf = hinstDLL;
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hZlib) {
            FreeLibrary(g_hZlib);
            g_hZlib = NULL;
        }
    }
    return TRUE;
}
