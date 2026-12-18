#ifndef AVIS_RICH_EXPORTS
#define AVIS_RICH_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <wchar.h>
#include "avis_rich.h"

typedef void* (__cdecl *PFN_CreateLexer)(const char* name);

static HMODULE         g_hSelfDll            = NULL;
static HMODULE         g_hScintilla          = NULL;
static HMODULE         g_hLexilla            = NULL;
static PFN_CreateLexer pfnCreateLexer        = NULL;
static wchar_t         g_customDir[MAX_PATH] = {0};

static HMODULE TryLoadFromDir(const wchar_t* dir, const wchar_t* dllName) {
    if (!dir || !dir[0] || !dllName || !dllName[0]) return NULL;
    wchar_t full[MAX_PATH] = {0};
    int dLen = lstrlenW(dir);
    int fLen = lstrlenW(dllName);
    if (dLen + fLen + 2 >= MAX_PATH) return NULL;

    lstrcpyW(full, dir);
    if (full[dLen - 1] != L'\\' && full[dLen - 1] != L'/') {
        full[dLen++] = L'\\';
        full[dLen] = L'\0';
    }
    lstrcpyW(full + dLen, dllName);

    HMODULE h = GetModuleHandleW(full);
    if (!h) h = LoadLibraryExW(full, NULL, LOAD_WITH_ALTERED_SEARCH_PATH);
    return h;
}

static HMODULE LoadEngineBinary(const wchar_t* dllName, const wchar_t* devSubDir) {
    HMODULE h = GetModuleHandleW(dllName);
    if (h) return h;

    /* 1. Custom directory set by PHP via AvisRich_InitDirA/W */
    if (g_customDir[0]) {
        h = TryLoadFromDir(g_customDir, dllName);
        if (h) return h;
    }

    /* 2. Sibling and relative paths from avis_rich.dll folder */
    if (g_hSelfDll) {
        wchar_t baseDir[MAX_PATH] = {0};
        DWORD len = GetModuleFileNameW(g_hSelfDll, baseDir, MAX_PATH);
        if (len > 0 && len < MAX_PATH) {
            int lastSlash = -1;
            for (int i = 0; baseDir[i]; i++) {
                if (baseDir[i] == L'\\' || baseDir[i] == L'/') lastSlash = i;
            }
            if (lastSlash > 0) {
                baseDir[lastSlash] = L'\0';

                /* 2a. Same folder as avis_rich.dll */
                h = TryLoadFromDir(baseDir, dllName);
                if (h) return h;

                /* 2b. redist\dll subfolder relative to ext */
                wchar_t sub[MAX_PATH] = {0};
                if (lstrlenW(baseDir) + 16 < MAX_PATH) {
                    lstrcpyW(sub, baseDir);
                    lstrcatW(sub, L"\\redist\\dll");
                    h = TryLoadFromDir(sub, dllName);
                    if (h) return h;
                }

                /* 2c. Project redist and dev bin folders relative to ext */
                if (lstrlenW(baseDir) + 48 < MAX_PATH) {
                    lstrcpyW(sub, baseDir);
                    lstrcatW(sub, L"\\..\\dll\\projects\\lex\\redist");
                    h = TryLoadFromDir(sub, dllName);
                    if (h) return h;

                    if (devSubDir && devSubDir[0]) {
                        lstrcpyW(sub, baseDir);
                        lstrcatW(sub, devSubDir);
                        h = TryLoadFromDir(sub, dllName);
                        if (h) return h;
                    }
                }
            }
        }
    }

    /* 3. Fallback to standard Windows search path */
    return LoadLibraryW(dllName);
}

int RichEngine_EnsureLoaded(void) {
    if (!g_hScintilla) {
        g_hScintilla = LoadEngineBinary(L"Scintilla.dll", L"\\..\\dll\\projects\\lex\\scintilla\\bin");
    }
    if (!g_hLexilla) {
        g_hLexilla = LoadEngineBinary(L"Lexilla.dll", L"\\..\\dll\\projects\\lex\\lexilla\\bin");
        if (!g_hLexilla) {
            g_hLexilla = LoadEngineBinary(L"lexilla.dll", L"\\..\\dll\\projects\\lex\\lexilla\\bin");
        }
    }
    if (g_hLexilla && !pfnCreateLexer) {
        pfnCreateLexer = (PFN_CreateLexer)GetProcAddress(g_hLexilla, "CreateLexer");
    }
    return (g_hScintilla != NULL) ? 1 : 0;
}

HMODULE RichEngine_GetScintillaInstance(void) {
    return g_hScintilla;
}

void* RichEngine_CreateLexer(const char* name) {
    RichEngine_EnsureLoaded();
    if (!pfnCreateLexer) return NULL;
    const char* target = (name && name[0]) ? name : "avis";
    void* pLexer = pfnCreateLexer(target);
    if (!pLexer && lstrcmpiA(target, "avis") != 0) {
        pLexer = pfnCreateLexer("avis");
    }
    return pLexer;
}

AVIS_RICH_API int AVIS_CALL AvisRich_InitDirW(const wchar_t* wEngineDir) {
    if (!wEngineDir || !wEngineDir[0]) return 0;
    lstrcpynW(g_customDir, wEngineDir, MAX_PATH);
    return RichEngine_EnsureLoaded();
}

AVIS_RICH_API int AVIS_CALL AvisRich_InitDirA(const char* utf8EngineDir) {
    if (!utf8EngineDir || !utf8EngineDir[0]) return 0;
    wchar_t wDir[MAX_PATH] = {0};
    if (MultiByteToWideChar(CP_UTF8, 0, utf8EngineDir, -1, wDir, MAX_PATH) <= 0) return 0;
    return AvisRich_InitDirW(wDir);
}

AVIS_RICH_API int AVIS_CALL AvisRich_IsReady(void) {
    return RichEngine_EnsureLoaded();
}

AVIS_RICH_API int AVIS_CALL AvisRich_GetEngineInfoA(char* outJsonBuf, int maxBytes) {
    if (!outJsonBuf || maxBytes <= 0) return 0;
    int ready = RichEngine_EnsureLoaded();
    int hasLex = (g_hLexilla != NULL && pfnCreateLexer != NULL) ? 1 : 0;
    wsprintfA(outJsonBuf, "{\"ready\":%s,\"scintilla\":%s,\"lexilla\":%s}",
        ready ? "true" : "false",
        g_hScintilla ? "true" : "false",
        hasLex ? "true" : "false");
    return lstrlenA(outJsonBuf);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        g_hSelfDll = hinstDLL;
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hLexilla) { FreeLibrary(g_hLexilla); g_hLexilla = NULL; }
        if (g_hScintilla) { FreeLibrary(g_hScintilla); g_hScintilla = NULL; }
    }
    return TRUE;
}
