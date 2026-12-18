#ifndef AVIS_WV2_EXPORTS
#define AVIS_WV2_EXPORTS
#endif
#ifndef CINTERFACE
#define CINTERFACE
#endif
#ifndef COBJMACROS
#define COBJMACROS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <objbase.h>
#include "WebView2.h"
#include "avis_wv2.h"

typedef struct _WV2_VIEW {
    HWND                      hostHwnd;
    int                       isHeadless;
    ICoreWebView2Controller*  controller;
    ICoreWebView2*            webview;
} WV2_VIEW;

typedef uint64_t (AVIS_CALL *PFN_CreateViewOnHost)(void* hostHwnd, int isHeadless, int x, int y, int w, int h);

static HMODULE               g_hHeadless      = NULL;
static PFN_CreateViewOnHost  pfnCreateOnHost  = NULL;

static int EnsureHeadlessLoaded(void) {
    if (pfnCreateOnHost) return 1;
    g_hHeadless = GetModuleHandleW(L"avis_wv2_headless.dll");
    if (!g_hHeadless) g_hHeadless = LoadLibraryW(L"avis_wv2_headless.dll");
    if (!g_hHeadless) g_hHeadless = LoadLibraryW(L"ext\\avis_wv2_headless.dll");
    if (!g_hHeadless) return 0;

    pfnCreateOnHost = (PFN_CreateViewOnHost)GetProcAddress(g_hHeadless, "AvisWv2_CreateViewOnHost");
    return (pfnCreateOnHost != NULL) ? 1 : 0;
}

AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_AttachHead(void* parentHwnd, int x, int y, int width, int height) {
    HWND hParent = (HWND)parentHwnd;
    if (!hParent || !IsWindow(hParent)) return 0;
    if (!EnsureHeadlessLoaded()) return 0;
    return pfnCreateOnHost(hParent, 0, x, y, width, height);
}

AVIS_WV2_API int AVIS_CALL AvisWv2_ResizeHead(uint64_t hView, int x, int y, int width, int height) {
    if (!hView) return 0;
    WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
    if (!v->controller) return 0;
    RECT bounds;
    bounds.left   = x;
    bounds.top    = y;
    bounds.right  = x + ((width > 0) ? width : 1);
    bounds.bottom = y + ((height > 0) ? height : 1);
    return SUCCEEDED(ICoreWebView2Controller_put_Bounds(v->controller, bounds)) ? 1 : 0;
}

AVIS_WV2_API int AVIS_CALL AvisWv2_ShowHead(uint64_t hView, int visible) {
    if (!hView) return 0;
    WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
    if (!v->controller) return 0;
    return SUCCEEDED(ICoreWebView2Controller_put_IsVisible(v->controller, visible ? TRUE : FALSE)) ? 1 : 0;
}

AVIS_WV2_API int AVIS_CALL AvisWv2_OpenDevTools(uint64_t hView) {
    if (!hView) return 0;
    WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
    if (!v->webview) return 0;
    return SUCCEEDED(ICoreWebView2_OpenDevToolsWindow(v->webview)) ? 1 : 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hHeadless) {
            FreeLibrary(g_hHeadless);
            g_hHeadless = NULL;
            pfnCreateOnHost = NULL;
        }
    }
    return TRUE;
}
