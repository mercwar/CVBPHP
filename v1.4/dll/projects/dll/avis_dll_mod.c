#include "avis_dll_internal.h"

typedef struct {
    HMODULE hMod;
    char    shortName[128];
} LoadedModEntry;

typedef struct {
    HMODULE hMod;
    FARPROC fnPtr;
    char    procName[160];
} ProcHashSlot;

static LoadedModEntry   g_mods[MAX_LOADED_MODS];
static int              g_modCount = 0;
static ProcHashSlot     g_procMap[PROC_HASH_SLOTS];

static CRITICAL_SECTION g_lock;
static volatile LONG    g_lockState = 0;

void AvisDll_Lock(void) {
    if (g_lockState != 2) {
        if (InterlockedCompareExchange(&g_lockState, 1, 0) == 0) {
            InitializeCriticalSection(&g_lock);
            InterlockedExchange(&g_lockState, 2);
        } else {
            while (g_lockState != 2) {
                YieldProcessor();
            }
        }
    }
    EnterCriticalSection(&g_lock);
}

void AvisDll_Unlock(void) {
    if (g_lockState == 2) {
        LeaveCriticalSection(&g_lock);
    }
}

void AvisDll_DestroyLock(void) {
    if (InterlockedExchange(&g_lockState, 0) == 2) {
        DeleteCriticalSection(&g_lock);
    }
}

static uint32_t HashProcKey(HMODULE hMod, const char* name) {
    uint64_t ptrVal = (uint64_t)(uintptr_t)hMod;
    uint32_t h = 2166136261u ^ (uint32_t)(ptrVal ^ (ptrVal >> 32));
    for (const unsigned char* p = (const unsigned char*)name; *p; p++) {
        h ^= *p;
        h *= 16777619u;
    }
    return h;
}

static void ExtractBaseNameA(const char* path, char* outName, size_t maxLen) {
    if (!path || !outName || maxLen == 0) return;
    const char* lastSlash = path;
    for (const char* p = path; *p; p++) {
        if (*p == '\\' || *p == '/') lastSlash = p + 1;
    }
    size_t i = 0;
    while (lastSlash[i] && i + 1 < maxLen) {
        char c = lastSlash[i];
        if (c >= 'A' && c <= 'Z') c = (char)(c + 32);
        outName[i++] = c;
    }
    outName[i] = '\0';
}

static void ExtractBaseNameW(const wchar_t* wPath, char* outName, size_t maxLen) {
    char utf8[MAX_PATH] = {0};
    WideCharToMultiByte(CP_UTF8, 0, wPath, -1, utf8, MAX_PATH, NULL, NULL);
    ExtractBaseNameA(utf8, outName, maxLen);
}

static void RegisterModule(HMODULE hMod, const char* baseName) {
    if (!hMod) return;
    for (int i = 0; i < g_modCount; i++) {
        if (g_mods[i].hMod == hMod) return;
    }
    if (g_modCount < MAX_LOADED_MODS) {
        g_mods[g_modCount].hMod = hMod;
        lstrcpynA(g_mods[g_modCount].shortName, baseName, sizeof(g_mods[g_modCount].shortName));
        g_modCount++;
    }
}

static HMODULE FindRegisteredModuleByName(const char* dllName) {
    char target[128] = {0};
    ExtractBaseNameA(dllName, target, sizeof(target));

    for (int i = 0; i < g_modCount; i++) {
        if (lstrcmpiA(g_mods[i].shortName, target) == 0) {
            return g_mods[i].hMod;
        }
    }

    char withExt[136] = {0};
    lstrcpynA(withExt, target, sizeof(withExt));
    lstrcatA(withExt, ".dll");
    for (int i = 0; i < g_modCount; i++) {
        if (lstrcmpiA(g_mods[i].shortName, withExt) == 0) {
            return g_mods[i].hMod;
        }
    }
    return NULL;
}


AVIS_DLL_API int AVIS_CALL AvisDll_AddSearchDirW(const wchar_t* wDirPath) {
    if (!wDirPath || !wDirPath[0]) return 0;
    SetDefaultDllDirectories(LOAD_LIBRARY_SEARCH_DEFAULT_DIRS | LOAD_LIBRARY_SEARCH_USER_DIRS);
    DLL_DIRECTORY_COOKIE cookie = AddDllDirectory(wDirPath);
    SetDllDirectoryW(wDirPath);
    return (cookie != NULL) ? 1 : 0;
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_LoadW(const wchar_t* wDllNameOrPath) {
    if (!wDllNameOrPath || !wDllNameOrPath[0]) return 0;
    AvisDll_Lock();

    HMODULE hMod = GetModuleHandleW(wDllNameOrPath);
    if (!hMod) {
        hMod = LoadLibraryExW(wDllNameOrPath, NULL, LOAD_WITH_ALTERED_SEARCH_PATH);
        if (!hMod) {
            hMod = LoadLibraryW(wDllNameOrPath);
        }
    }

    if (hMod) {
        char base[128] = {0};
        ExtractBaseNameW(wDllNameOrPath, base, sizeof(base));
        RegisterModule(hMod, base);
    }

    AvisDll_Unlock();
    return (uint64_t)(uintptr_t)hMod;
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_LoadA(const char* dllNameOrPath) {
    if (!dllNameOrPath || !dllNameOrPath[0]) return 0;
    wchar_t wPath[MAX_PATH] = {0};
    MultiByteToWideChar(CP_UTF8, 0, dllNameOrPath, -1, wPath, MAX_PATH);
    return AvisDll_LoadW(wPath);
}

AVIS_DLL_API int AVIS_CALL AvisDll_Free(uint64_t hModule) {
    HMODULE hMod = (HMODULE)(uintptr_t)hModule;
    if (!hMod) return 0;

    AvisDll_Lock();

    for (uint32_t i = 0; i < PROC_HASH_SLOTS; i++) {
        if (g_procMap[i].hMod == hMod) {
            g_procMap[i].hMod = NULL;
            g_procMap[i].fnPtr = NULL;
            g_procMap[i].procName[0] = '\0';
        }
    }

    int modWrite = 0;
    for (int i = 0; i < g_modCount; i++) {
        if (g_mods[i].hMod != hMod) {
            g_mods[modWrite++] = g_mods[i];
        }
    }
    g_modCount = modWrite;

    BOOL ok = FreeLibrary(hMod);
    AvisDll_Unlock();
    return ok ? 1 : 0;
}

AVIS_DLL_API void AVIS_CALL AvisDll_FreeAll(void) {
    AvisDll_Lock();

    for (int i = g_modCount - 1; i >= 0; i--) {
        if (g_mods[i].hMod) {
            FreeLibrary(g_mods[i].hMod);
        }
    }
    SecureZeroMemory(g_mods, sizeof(g_mods));
    SecureZeroMemory(g_procMap, sizeof(g_procMap));
    g_modCount = 0;

    AvisDll_Unlock();
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_GetProc(uint64_t hModule, const char* procName) {
    HMODULE hMod = (HMODULE)(uintptr_t)hModule;
    if (!hMod || !procName || !procName[0]) return 0;

    uint32_t mask = PROC_HASH_SLOTS - 1u;
    uint32_t idx  = HashProcKey(hMod, procName) & mask;

    AvisDll_Lock();

    for (uint32_t step = 0; step < 64; step++) {
        uint32_t slot = (idx + step) & mask;
        if (g_procMap[slot].hMod == hMod && lstrcmpA(g_procMap[slot].procName, procName) == 0) {
            FARPROC cached = g_procMap[slot].fnPtr;
            AvisDll_Unlock();
            return (uint64_t)(uintptr_t)cached;
        }
        if (g_procMap[slot].hMod == NULL) {
            break;
        }
    }

    FARPROC fn = GetProcAddress(hMod, procName);
    if (fn) {
        for (uint32_t step = 0; step < 64; step++) {
            uint32_t slot = (idx + step) & mask;
            if (g_procMap[slot].hMod == NULL) {
                g_procMap[slot].hMod = hMod;
                g_procMap[slot].fnPtr = fn;
                lstrcpynA(g_procMap[slot].procName, procName, sizeof(g_procMap[slot].procName));
                break;
            }
        }
    }

    AvisDll_Unlock();
    return (uint64_t)(uintptr_t)fn;
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Resolve(const char* dllName, const char* procName) {
    if (!dllName || !procName) return 0;

    AvisDll_Lock();
    HMODULE hMod = FindRegisteredModuleByName(dllName);
    AvisDll_Unlock();

    if (!hMod) {
        hMod = (HMODULE)(uintptr_t)AvisDll_LoadA(dllName);
    }
    if (!hMod) return 0;

    return AvisDll_GetProc((uint64_t)(uintptr_t)hMod, procName);
}

AVIS_DLL_API uint32_t AVIS_CALL AvisDll_GetLastError(void) {
    return (uint32_t)GetLastError();
}

AVIS_DLL_API int AVIS_CALL AvisDll_GetLoadedCount(void) {
    return g_modCount;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH) {
        AvisDll_DestroyLock();
    }
    return TRUE;
}
