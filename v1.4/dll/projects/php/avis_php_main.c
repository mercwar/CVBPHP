#ifndef AVIS_PHP_EXPORTS
#define AVIS_PHP_EXPORTS
#endif

#include "avis_php.h"

typedef void* (AVIS_CALL *PFN_RootResolveWin32)(const char* funcName);
typedef int   (AVIS_CALL *PFN_RootUtf8ToWide)(const char* utf8, AVIS_WCHAR* outWide, int maxChars);
typedef int   (AVIS_CALL *PFN_RootWideToUtf8)(const AVIS_WCHAR* wide, char* outUtf8, int maxBytes);
typedef int   (AVIS_CALL *PFN_ConDcExecute)(const char* mode, const char* path, const char* name, const char* extension);

static AVIS_HANDLE          g_hSelf        = NULL;
static AVIS_HANDLE          g_hRootDll     = NULL;
static AVIS_HANDLE          g_hTrackerDll  = NULL;
static AVIS_HANDLE          g_hFioDll      = NULL;
static AVIS_HANDLE          g_hJsonDll     = NULL;
static AVIS_HANDLE          g_hConsoleDll  = NULL;

static PFN_RootResolveWin32 pfnRootWin32   = NULL;
static PFN_RootUtf8ToWide   pfnUtf8ToWide  = NULL;
static PFN_RootWideToUtf8   pfnWideToUtf8  = NULL;

static AVIS_PHP_INSTANCE    g_phpState;

static void CopyWideSafe(AVIS_WCHAR* dst, const AVIS_WCHAR* src, size_t maxChars) {
    if (!dst || maxChars == 0) return;
    if (!src) {
        dst[0] = L'\0';
        return;
    }
    size_t i = 0;
    while (i < maxChars - 1 && src[i] != L'\0') {
        dst[i] = src[i];
        i++;
    }
    dst[i] = L'\0';
}

static int EqualsNoCaseW(const AVIS_WCHAR* a, const AVIS_WCHAR* b) {
    if (!a || !b) return 0;
    size_t i = 0;
    while (a[i] && b[i]) {
        AVIS_WCHAR ca = (a[i] >= L'A' && a[i] <= L'Z') ? (AVIS_WCHAR)(a[i] + 32) : a[i];
        AVIS_WCHAR cb = (b[i] >= L'A' && b[i] <= L'Z') ? (AVIS_WCHAR)(b[i] + 32) : b[i];
        if (ca != cb) return 0;
        i++;
    }
    return (a[i] == L'\0' && b[i] == L'\0') ? 1 : 0;
}

void AvisPhp_SetLastErrorW(const AVIS_WCHAR* wMsg) {
    CopyWideSafe(g_phpState.lastError, wMsg ? wMsg : L"", 512);
}

AVIS_PHP_API uint32_t AVIS_CALL AvisPhp_GetLastErrorW(AVIS_WCHAR* outWideBuf, int maxChars) {
    size_t len = 0;
    while (g_phpState.lastError[len] != L'\0') len++;
    if (outWideBuf && maxChars > 0) {
        CopyWideSafe(outWideBuf, g_phpState.lastError, (size_t)maxChars);
    }
    return (uint32_t)len;
}

static HMODULE TryLoadFromSelfDir(const AVIS_WCHAR* dllName) {
    if (!g_hSelf || !dllName || !dllName[0]) return NULL;
    AVIS_WCHAR pathBuf[MAX_PATH];
    DWORD n = GetModuleFileNameW((HMODULE)g_hSelf, pathBuf, MAX_PATH);
    if (n == 0 || n >= MAX_PATH) return NULL;

    while (n > 0 && pathBuf[n - 1] != L'\\' && pathBuf[n - 1] != L'/') {
        n--;
    }

    size_t idx = (size_t)n;
    const AVIS_WCHAR* name = dllName;
    while (*name && idx < MAX_PATH - 1) {
        pathBuf[idx++] = *name++;
    }
    pathBuf[idx] = L'\0';

    HMODULE hMod = GetModuleHandleW(pathBuf);
    if (hMod) return hMod;
    return LoadLibraryW(pathBuf);
}

AVIS_HANDLE AvisPhp_GetModuleHandle(const AVIS_WCHAR* dllName) {
    if (!dllName || !dllName[0]) return NULL;

    HMODULE hMod = GetModuleHandleW(dllName);
    if (hMod) return (AVIS_HANDLE)hMod;

    hMod = TryLoadFromSelfDir(dllName);
    if (hMod) return (AVIS_HANDLE)hMod;

    AVIS_WCHAR pathBuf[MAX_PATH];
    const AVIS_WCHAR* prefixes[] = {
        L"ext\\redist\\dll\\",
        L"redist\\dll\\",
        L"ext\\",
        L""
    };

    for (size_t p = 0; p < 4; p++) {
        size_t idx = 0;
        const AVIS_WCHAR* pre = prefixes[p];
        while (*pre && idx < MAX_PATH - 1) pathBuf[idx++] = *pre++;
        const AVIS_WCHAR* name = dllName;
        while (*name && idx < MAX_PATH - 1) pathBuf[idx++] = *name++;
        pathBuf[idx] = L'\0';

        hMod = GetModuleHandleW(pathBuf);
        if (hMod) return (AVIS_HANDLE)hMod;

        hMod = LoadLibraryW(pathBuf);
        if (hMod) return (AVIS_HANDLE)hMod;
    }

    return NULL;
}

int AvisPhp_BindHostDependencies(void) {
    if (g_hRootDll && g_hTrackerDll && g_hFioDll && g_hJsonDll && g_hConsoleDll &&
        pfnRootWin32 && pfnUtf8ToWide && pfnWideToUtf8) {
        return 1;
    }

    g_hRootDll = AvisPhp_GetModuleHandle(L"avis_root.dll");
    if (!g_hRootDll) {
        AvisPhp_SetLastErrorW(L"Failed to locate or load avis_root.dll.");
        return 0;
    }

    g_hTrackerDll = AvisPhp_GetModuleHandle(L"avis_tracker.dll");
    if (!g_hTrackerDll) {
        AvisPhp_SetLastErrorW(L"Failed to locate or load avis_tracker.dll.");
        return 0;
    }

    g_hFioDll = AvisPhp_GetModuleHandle(L"avis_fio.dll");
    if (!g_hFioDll) {
        AvisPhp_SetLastErrorW(L"Failed to locate or load avis_fio.dll.");
        return 0;
    }

    g_hJsonDll = AvisPhp_GetModuleHandle(L"avis_json.dll");
    if (!g_hJsonDll) {
        AvisPhp_SetLastErrorW(L"Failed to locate or load avis_json.dll.");
        return 0;
    }

    g_hConsoleDll = AvisPhp_GetModuleHandle(L"avis_console.dll");
    if (!g_hConsoleDll) {
        AvisPhp_SetLastErrorW(L"Failed to locate or load avis_console.dll.");
        return 0;
    }

    pfnRootWin32  = (PFN_RootResolveWin32)GetProcAddress((HMODULE)g_hRootDll, "AvisRoot_ResolveWin32");
    pfnUtf8ToWide = (PFN_RootUtf8ToWide)GetProcAddress((HMODULE)g_hRootDll, "AvisRoot_Utf8ToWide");
    pfnWideToUtf8 = (PFN_RootWideToUtf8)GetProcAddress((HMODULE)g_hRootDll, "AvisRoot_WideToUtf8");

    if (!pfnRootWin32 || !pfnUtf8ToWide || !pfnWideToUtf8) {
        AvisPhp_SetLastErrorW(L"avis_root.dll missing required exports (AvisRoot_ResolveWin32 / Utf8 / Wide).");
        return 0;
    }

    return 1;
}

int AvisPhp_CallConsoleExecute(const char* mode, const char* path, const char* name, const char* extension) {
    if (!AvisPhp_BindHostDependencies() || !g_hConsoleDll) return 0;
    PFN_ConDcExecute fn = (PFN_ConDcExecute)GetProcAddress((HMODULE)g_hConsoleDll, "DC_Execute");
    return fn ? fn(mode, path, name, extension) : 0;
}

void* AvisPhp_Win32Proc(const char* funcName) {
    if (!funcName || !funcName[0]) return NULL;
    if (!pfnRootWin32 && !AvisPhp_BindHostDependencies()) return NULL;
    return pfnRootWin32 ? pfnRootWin32(funcName) : NULL;
}

int AvisPhp_Utf8ToWide(const char* utf8, AVIS_WCHAR* outWide, int maxChars) {
    if (!utf8 || !outWide || maxChars <= 0) return 0;
    if (pfnUtf8ToWide) return pfnUtf8ToWide(utf8, outWide, maxChars);
    return MultiByteToWideChar(CP_UTF8, 0, utf8, -1, outWide, maxChars);
}

int AvisPhp_WideToUtf8(const AVIS_WCHAR* wide, char* outUtf8, int maxBytes) {
    if (!wide || !outUtf8 || maxBytes <= 0) return 0;
    if (pfnWideToUtf8) return pfnWideToUtf8(wide, outUtf8, maxBytes);
    return WideCharToMultiByte(CP_UTF8, 0, wide, -1, outUtf8, maxBytes, NULL, NULL);
}

AVIS_PHP_INSTANCE* AvisPhp_GetState(void) {
    return &g_phpState;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        g_hSelf = (AVIS_HANDLE)hinstDLL;
        DisableThreadLibraryCalls(hinstDLL);
        SecureZeroMemory(&g_phpState, sizeof(g_phpState));
        AvisPhp_StreamInit();
    } else if (fdwReason == DLL_PROCESS_DETACH) {
        AvisPhp_StreamFreeAll();
    }
    return TRUE;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_IsReady(void) {
    return AvisPhp_BindHostDependencies();
}

AVIS_PHP_API int AVIS_CALL AvisPhp_SetIniFileW(const AVIS_WCHAR* wIniPath) {
    CopyWideSafe(g_phpState.iniPath, wIniPath, MAX_PATH);
    AvisPhp_SyncSessionToTracker();
    return 1;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_SetSessionFileW(const AVIS_WCHAR* wSessionFilePath) {
    CopyWideSafe(g_phpState.sessionFilePath, wSessionFilePath, MAX_PATH);
    AvisPhp_SyncSessionToTracker();
    return 1;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_InitAppW(const AVIS_WCHAR* wIniPath, const AVIS_WCHAR* wSessionFilePath) {
    if (!AvisPhp_BindHostDependencies()) return 0;

    if (wIniPath && wIniPath[0]) CopyWideSafe(g_phpState.iniPath, wIniPath, MAX_PATH);
    if (wSessionFilePath && wSessionFilePath[0]) CopyWideSafe(g_phpState.sessionFilePath, wSessionFilePath, MAX_PATH);

    char iniUtf8[MAX_PATH * 2] = { 0 };
    if (g_phpState.iniPath[0]) {
        AvisPhp_WideToUtf8(g_phpState.iniPath, iniUtf8, (int)sizeof(iniUtf8));
    }

    if (!AvisPhp_SapiStartup(iniUtf8[0] ? iniUtf8 : NULL)) {
        AvisPhp_SetLastErrorW(L"PHP SAPI startup failed (check php8ts.dll and php.ini).");
        return 0;
    }

    g_phpState.isInitialized = 1;
    AvisPhp_SetLastErrorW(L"");
    AvisPhp_SyncSessionToTracker();
    return 1;
}

AVIS_PHP_API void AVIS_CALL AvisPhp_ShutdownApp(void) {
    if (!g_phpState.isInitialized) return;
    AvisPhp_SapiShutdown();
    g_phpState.isInitialized = 0;
    AvisPhp_SyncSessionToTracker();
}

AVIS_PHP_API int AVIS_CALL AvisPhp_RunFileW(const AVIS_WCHAR* wScriptPath) {
    if (!wScriptPath || !wScriptPath[0]) {
        AvisPhp_SetLastErrorW(L"AvisPhp_RunFileW: empty script path.");
        return 0;
    }
    if (!AvisPhp_BindHostDependencies()) return 0;

    if (!g_phpState.isInitialized) {
        if (!AvisPhp_InitAppW(NULL, NULL)) return 0;
    }

    CopyWideSafe(g_phpState.activeScriptPath, wScriptPath, MAX_PATH);
    AvisPhp_StreamClear();

    char scriptUtf8[MAX_PATH * 2]  = { 0 };
    char sessionUtf8[MAX_PATH * 2] = { 0 };
    AvisPhp_WideToUtf8(wScriptPath, scriptUtf8, (int)sizeof(scriptUtf8));
    if (g_phpState.sessionFilePath[0]) {
        AvisPhp_WideToUtf8(g_phpState.sessionFilePath, sessionUtf8, (int)sizeof(sessionUtf8));
    }

    g_phpState.isRequestActive = 1;
    int ok = AvisPhp_SapiExecFile(scriptUtf8, sessionUtf8[0] ? sessionUtf8 : NULL);
    g_phpState.isRequestActive = 0;
    g_phpState.requestCount++;
    g_phpState.lastExitStatus = ok ? 0 : 1;

    if (!ok) {
        AvisPhp_SetLastErrorW(L"PHP script execution failed or threw an uncaught fatal error.");
    }
    AvisPhp_SyncSessionToTracker();
    return ok;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_EvalW(const AVIS_WCHAR* wPhpCode) {
    if (!wPhpCode || !wPhpCode[0]) {
        AvisPhp_SetLastErrorW(L"AvisPhp_EvalW: empty PHP code string.");
        return 0;
    }
    if (!AvisPhp_BindHostDependencies()) return 0;

    if (!g_phpState.isInitialized) {
        if (!AvisPhp_InitAppW(NULL, NULL)) return 0;
    }

    AvisPhp_StreamClear();

    size_t wLen = 0;
    while (wPhpCode[wLen]) wLen++;
    if (wLen > (SIZE_MAX / 4) - 2) {
        AvisPhp_SetLastErrorW(L"AvisPhp_EvalW: code string too large.");
        return 0;
    }
    int maxUtf8 = (int)((wLen + 1) * 4);

    HANDLE hHeap = GetProcessHeap();
    char* codeUtf8 = (char*)HeapAlloc(hHeap, HEAP_ZERO_MEMORY, (SIZE_T)maxUtf8);
    if (!codeUtf8) {
        AvisPhp_SetLastErrorW(L"AvisPhp_EvalW: out of heap memory.");
        return 0;
    }

    if (!AvisPhp_WideToUtf8(wPhpCode, codeUtf8, maxUtf8)) {
        HeapFree(hHeap, 0, codeUtf8);
        AvisPhp_SetLastErrorW(L"AvisPhp_EvalW: UTF-8 conversion failed.");
        return 0;
    }

    char sessionUtf8[MAX_PATH * 2] = { 0 };
    if (g_phpState.sessionFilePath[0]) {
        AvisPhp_WideToUtf8(g_phpState.sessionFilePath, sessionUtf8, (int)sizeof(sessionUtf8));
    }

    g_phpState.isRequestActive = 1;
    int ok = AvisPhp_SapiEvalCode(codeUtf8, sessionUtf8[0] ? sessionUtf8 : NULL);
    g_phpState.isRequestActive = 0;
    g_phpState.requestCount++;
    g_phpState.lastExitStatus = ok ? 0 : 1;

    HeapFree(hHeap, 0, codeUtf8);

    if (!ok) {
        AvisPhp_SetLastErrorW(L"PHP inline eval failed.");
    }
    AvisPhp_SyncSessionToTracker();
    return ok;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_CommandW(const AVIS_WCHAR* wCmd, const AVIS_WCHAR* wArg1, const AVIS_WCHAR* wArg2) {
    if (!wCmd || !wCmd[0]) return 0;
    if (EqualsNoCaseW(wCmd, L"init"))     return AvisPhp_InitAppW(wArg1, wArg2);
    if (EqualsNoCaseW(wCmd, L"ini"))      return AvisPhp_SetIniFileW(wArg1);
    if (EqualsNoCaseW(wCmd, L"session"))  return AvisPhp_SetSessionFileW(wArg1);
    if (EqualsNoCaseW(wCmd, L"run"))      return AvisPhp_RunFileW(wArg1);
    if (EqualsNoCaseW(wCmd, L"eval"))     return AvisPhp_EvalW(wArg1);
    if (EqualsNoCaseW(wCmd, L"save"))     return AvisPhp_StreamFlushToFileW(wArg1);
    if (EqualsNoCaseW(wCmd, L"clear"))    { AvisPhp_StreamClear(); return 1; }
    if (EqualsNoCaseW(wCmd, L"shutdown")) { AvisPhp_ShutdownApp(); return 1; }
    if (EqualsNoCaseW(wCmd, L"migrate_title")) {
        if (!wArg1 || !wArg1[0]) return 0;
        HWND hMain = FindWindowW(NULL, wArg1);
        if (!hMain) return 0;
        HWND hTarget = (wArg2 && wArg2[0]) ? FindWindowExW(hMain, NULL, wArg2, NULL) : hMain;
        return AvisPhp_StreamPushToHwnd((AVIS_HANDLE)hTarget);
    }
    AvisPhp_SetLastErrorW(L"AvisPhp_CommandW: unknown command.");
    return 0;
}