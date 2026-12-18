#ifndef AVIS_WV2_EXPORTS
#define AVIS_WV2_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_wv2.h"

static HMODULE g_hSelf     = NULL;
static HMODULE g_hHeadless = NULL;
static HMODULE g_hHead     = NULL;

static HMODULE LoadSiblingDll(const wchar_t* dllName) {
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

static void EnsureModulesLoaded(void) {
    if (!g_hHeadless) g_hHeadless = LoadSiblingDll(L"avis_wv2_headless.dll");
    if (!g_hHead && g_hHeadless) g_hHead = LoadSiblingDll(L"avis_wv2_head.dll");
}

#define RESOLVE_HL(retType, fnName, sig, args) \
    do { \
        EnsureModulesLoaded(); \
        typedef retType (AVIS_CALL *PFN) sig; \
        static PFN s_fn = NULL; \
        if (!s_fn && g_hHeadless) s_fn = (PFN)GetProcAddress(g_hHeadless, #fnName); \
        return s_fn ? s_fn args : (retType)0; \
    } while (0)

#define RESOLVE_HL_VOID(fnName, sig, args) \
    do { \
        EnsureModulesLoaded(); \
        typedef void (AVIS_CALL *PFN) sig; \
        static PFN s_fn = NULL; \
        if (!s_fn && g_hHeadless) s_fn = (PFN)GetProcAddress(g_hHeadless, #fnName); \
        if (s_fn) s_fn args; \
    } while (0)

#define RESOLVE_HD(retType, fnName, sig, args) \
    do { \
        EnsureModulesLoaded(); \
        typedef retType (AVIS_CALL *PFN) sig; \
        static PFN s_fn = NULL; \
        if (!s_fn && g_hHead) s_fn = (PFN)GetProcAddress(g_hHead, #fnName); \
        return s_fn ? s_fn args : (retType)0; \
    } while (0)

// --- Forwarded Headless Ports ---
AVIS_WV2_API int AVIS_CALL AvisWv2_InitHeadlessW(const wchar_t* wUserDataDir, const wchar_t* wExtraArgs) {
    RESOLVE_HL(int, AvisWv2_InitHeadlessW, (const wchar_t*, const wchar_t*), (wUserDataDir, wExtraArgs));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_InitHeadlessA(const char* utf8UserDataDir, const char* utf8ExtraArgs) {
    RESOLVE_HL(int, AvisWv2_InitHeadlessA, (const char*, const char*), (utf8UserDataDir, utf8ExtraArgs));
}
AVIS_WV2_API void AVIS_CALL AvisWv2_Shutdown(void) {
    RESOLVE_HL_VOID(AvisWv2_Shutdown, (void), ());
}
AVIS_WV2_API int AVIS_CALL AvisWv2_IsReady(void) {
    RESOLVE_HL(int, AvisWv2_IsReady, (void), ());
}
AVIS_WV2_API void AVIS_CALL AvisWv2_PumpEvents(int maxIterations) {
    RESOLVE_HL_VOID(AvisWv2_PumpEvents, (int), (maxIterations));
}
AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateHeadless(void) {
    RESOLVE_HL(uint64_t, AvisWv2_CreateHeadless, (void), ());
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Close(uint64_t hView) {
    RESOLVE_HL(int, AvisWv2_Close, (uint64_t), (hView));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_NavigateW(uint64_t hView, const wchar_t* wUrl) {
    RESOLVE_HL(int, AvisWv2_NavigateW, (uint64_t, const wchar_t*), (hView, wUrl));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_NavigateA(uint64_t hView, const char* utf8Url) {
    RESOLVE_HL(int, AvisWv2_NavigateA, (uint64_t, const char*), (hView, utf8Url));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_SetHtmlW(uint64_t hView, const wchar_t* wHtml) {
    RESOLVE_HL(int, AvisWv2_SetHtmlW, (uint64_t, const wchar_t*), (hView, wHtml));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_SetHtmlA(uint64_t hView, const char* utf8Html) {
    RESOLVE_HL(int, AvisWv2_SetHtmlA, (uint64_t, const char*), (hView, utf8Html));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Reload(uint64_t hView) {
    RESOLVE_HL(int, AvisWv2_Reload, (uint64_t), (hView));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Stop(uint64_t hView) {
    RESOLVE_HL(int, AvisWv2_Stop, (uint64_t), (hView));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetUrlW(uint64_t hView, wchar_t* outBuf, int maxChars) {
    RESOLVE_HL(int, AvisWv2_GetUrlW, (uint64_t, wchar_t*, int), (hView, outBuf, maxChars));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetUrlA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
    RESOLVE_HL(int, AvisWv2_GetUrlA, (uint64_t, char*, int), (hView, outUtf8Buf, maxBytes));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetTitleW(uint64_t hView, wchar_t* outBuf, int maxChars) {
    RESOLVE_HL(int, AvisWv2_GetTitleW, (uint64_t, wchar_t*, int), (hView, outBuf, maxChars));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetTitleA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
    RESOLVE_HL(int, AvisWv2_GetTitleA, (uint64_t, char*, int), (hView, outUtf8Buf, maxBytes));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ExecScriptW(uint64_t hView, const wchar_t* wJsCode, wchar_t* outResultBuf, int maxChars, int timeoutMs) {
    RESOLVE_HL(int, AvisWv2_ExecScriptW, (uint64_t, const wchar_t*, wchar_t*, int, int), (hView, wJsCode, outResultBuf, maxChars, timeoutMs));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ExecScriptA(uint64_t hView, const char* utf8JsCode, char* outUtf8ResultBuf, int maxBytes, int timeoutMs) {
    RESOLVE_HL(int, AvisWv2_ExecScriptA, (uint64_t, const char*, char*, int, int), (hView, utf8JsCode, outUtf8ResultBuf, maxBytes, timeoutMs));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PostMessageW(uint64_t hView, const wchar_t* wJsonOrText) {
    RESOLVE_HL(int, AvisWv2_PostMessageW, (uint64_t, const wchar_t*), (hView, wJsonOrText));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PostMessageA(uint64_t hView, const char* utf8JsonOrText) {
    RESOLVE_HL(int, AvisWv2_PostMessageA, (uint64_t, const char*), (hView, utf8JsonOrText));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PopMessageW(uint64_t hView, wchar_t* outBuf, int maxChars) {
    RESOLVE_HL(int, AvisWv2_PopMessageW, (uint64_t, wchar_t*, int), (hView, outBuf, maxChars));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PopMessageA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
    RESOLVE_HL(int, AvisWv2_PopMessageA, (uint64_t, char*, int), (hView, outUtf8Buf, maxBytes));
}

// --- Forwarded GUI Head Ports ---
AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_AttachHead(void* parentHwnd, int x, int y, int width, int height) {
    RESOLVE_HD(uint64_t, AvisWv2_AttachHead, (void*, int, int, int, int), (parentHwnd, x, y, width, height));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ResizeHead(uint64_t hView, int x, int y, int width, int height) {
    RESOLVE_HD(int, AvisWv2_ResizeHead, (uint64_t, int, int, int, int), (hView, x, y, width, height));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ShowHead(uint64_t hView, int visible) {
    RESOLVE_HD(int, AvisWv2_ShowHead, (uint64_t, int), (hView, visible));
}
AVIS_WV2_API int AVIS_CALL AvisWv2_OpenDevTools(uint64_t hView) {
    RESOLVE_HD(int, AvisWv2_OpenDevTools, (uint64_t), (hView));
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        g_hSelf = hinstDLL;
        DisableThreadLibraryCalls(hinstDLL);
        EnsureModulesLoaded();
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hHead)     { FreeLibrary(g_hHead);     g_hHead = NULL; }
        if (g_hHeadless) { FreeLibrary(g_hHeadless); g_hHeadless = NULL; }
    }
    return TRUE;
}
