#include "wv2_hl_internal.h"

ICoreWebView2Environment* g_pEnv    = NULL;
static int                g_comInit = 0;

void* Wv2_Alloc(size_t bytes) {
    return HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, bytes);
}

void Wv2_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

wchar_t* Wv2_ToWide(const char* utf8) {
    if (!utf8 || !utf8[0]) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)Wv2_Alloc((size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

int Wv2_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

void Wv2_PumpSlice(int maxIterations) {
    MSG msg;
    int count = 0;
    while (count < maxIterations && PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) {
        TranslateMessage(&msg);
        DispatchMessageW(&msg);
        count++;
    }
}

typedef struct _ENV_HANDLER {
    ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandlerVtbl* lpVtbl;
    volatile LONG refCount;
    volatile int  done;
    HRESULT       hr;
} ENV_HANDLER;

static HRESULT STDMETHODCALLTYPE EnvHandler_QueryInterface(ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler* This, REFIID riid, void** ppv) {
    if (!ppv) return E_POINTER;
    if (IsEqualIID(riid, &IID_IUnknown) || IsEqualIID(riid, &IID_ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler)) {
        *ppv = This;
        InterlockedIncrement(&((ENV_HANDLER*)This)->refCount);
        return S_OK;
    }
    *ppv = NULL;
    return E_NOINTERFACE;
}
static ULONG STDMETHODCALLTYPE EnvHandler_AddRef(ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler* This) {
    return (ULONG)InterlockedIncrement(&((ENV_HANDLER*)This)->refCount);
}
static ULONG STDMETHODCALLTYPE EnvHandler_Release(ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler* This) {
    ULONG r = (ULONG)InterlockedDecrement(&((ENV_HANDLER*)This)->refCount);
    if (r == 0) Wv2_Free(This);
    return r;
}
static HRESULT STDMETHODCALLTYPE EnvHandler_Invoke(ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler* This, HRESULT result, ICoreWebView2Environment* env) {
    ENV_HANDLER* h = (ENV_HANDLER*)This;
    h->hr = result;
    if (SUCCEEDED(result) && env) {
        ICoreWebView2Environment_AddRef(env);
        g_pEnv = env;
    }
    h->done = 1;
    return S_OK;
}
static ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandlerVtbl g_envHandlerVtbl = {
    EnvHandler_QueryInterface, EnvHandler_AddRef, EnvHandler_Release, EnvHandler_Invoke
};

typedef struct _CTRL_HANDLER {
    ICoreWebView2CreateCoreWebView2ControllerCompletedHandlerVtbl* lpVtbl;
    volatile LONG refCount;
    volatile int  done;
    HRESULT       hr;
    WV2_VIEW*     view;
    RECT          bounds;
} CTRL_HANDLER;

static HRESULT STDMETHODCALLTYPE CtrlHandler_QueryInterface(ICoreWebView2CreateCoreWebView2ControllerCompletedHandler* This, REFIID riid, void** ppv) {
    if (!ppv) return E_POINTER;
    if (IsEqualIID(riid, &IID_IUnknown) || IsEqualIID(riid, &IID_ICoreWebView2CreateCoreWebView2ControllerCompletedHandler)) {
        *ppv = This;
        InterlockedIncrement(&((CTRL_HANDLER*)This)->refCount);
        return S_OK;
    }
    *ppv = NULL;
    return E_NOINTERFACE;
}
static ULONG STDMETHODCALLTYPE CtrlHandler_AddRef(ICoreWebView2CreateCoreWebView2ControllerCompletedHandler* This) {
    return (ULONG)InterlockedIncrement(&((CTRL_HANDLER*)This)->refCount);
}
static ULONG STDMETHODCALLTYPE CtrlHandler_Release(ICoreWebView2CreateCoreWebView2ControllerCompletedHandler* This) {
    ULONG r = (ULONG)InterlockedDecrement(&((CTRL_HANDLER*)This)->refCount);
    if (r == 0) Wv2_Free(This);
    return r;
}
static HRESULT STDMETHODCALLTYPE CtrlHandler_Invoke(ICoreWebView2CreateCoreWebView2ControllerCompletedHandler* This, HRESULT result, ICoreWebView2Controller* ctrl) {
    CTRL_HANDLER* h = (CTRL_HANDLER*)This;
    h->hr = result;
    if (SUCCEEDED(result) && ctrl && h->view) {
        ICoreWebView2Controller_AddRef(ctrl);
        h->view->controller = ctrl;
        ICoreWebView2Controller_get_CoreWebView2(ctrl, &h->view->webview);
        ICoreWebView2Controller_put_Bounds(ctrl, h->bounds);
        ICoreWebView2Controller_put_IsVisible(ctrl, h->view->isHeadless ? FALSE : TRUE);

        if (h->view->webview) {
            ICoreWebView2Settings* settings = NULL;
            if (SUCCEEDED(ICoreWebView2_get_Settings(h->view->webview, &settings)) && settings) {
                ICoreWebView2Settings_put_IsScriptEnabled(settings, TRUE);
                ICoreWebView2Settings_put_IsWebMessageEnabled(settings, TRUE);
                ICoreWebView2Settings_put_AreDefaultScriptDialogsEnabled(settings, h->view->isHeadless ? FALSE : TRUE);
                ICoreWebView2Settings_put_IsStatusBarEnabled(settings, FALSE);
                ICoreWebView2Settings_put_AreDevToolsEnabled(settings, TRUE);
                ICoreWebView2Settings_put_AreHostObjectsAllowed(settings, TRUE);
                ICoreWebView2Settings_Release(settings);
            }
            Wv2_AttachMessageListener(h->view);
        }
    }
    h->done = 1;
    return S_OK;
}
static ICoreWebView2CreateCoreWebView2ControllerCompletedHandlerVtbl g_ctrlHandlerVtbl = {
    CtrlHandler_QueryInterface, CtrlHandler_AddRef, CtrlHandler_Release, CtrlHandler_Invoke
};

AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateViewOnHost(void* hostHwnd, int isHeadless, int x, int y, int w, int h) {
    if (!g_pEnv && !AvisWv2_InitHeadlessW(NULL, NULL)) return 0;
    if (!hostHwnd) return 0;

    WV2_VIEW* view = (WV2_VIEW*)Wv2_Alloc(sizeof(WV2_VIEW));
    if (!view) return 0;
    view->hostHwnd   = (HWND)hostHwnd;
    view->isHeadless = isHeadless;

    CTRL_HANDLER* ch = (CTRL_HANDLER*)Wv2_Alloc(sizeof(CTRL_HANDLER));
    if (!ch) {
        Wv2_Free(view);
        return 0;
    }
    ch->lpVtbl        = &g_ctrlHandlerVtbl;
    ch->refCount      = 1;
    ch->view          = view;
    ch->bounds.left   = x;
    ch->bounds.top    = y;
    ch->bounds.right  = x + ((w > 0) ? w : 1);
    ch->bounds.bottom = y + ((h > 0) ? h : 1);

    HRESULT hrCall = ICoreWebView2Environment_CreateCoreWebView2Controller(
        g_pEnv, (HWND)hostHwnd, (ICoreWebView2CreateCoreWebView2ControllerCompletedHandler*)ch
    );
    if (FAILED(hrCall)) {
        CtrlHandler_Release((ICoreWebView2CreateCoreWebView2ControllerCompletedHandler*)ch);
        Wv2_Free(view);
        return 0;
    }

    ULONGLONG start = GetTickCount64();
    while (!ch->done && (GetTickCount64() - start) < 10000ULL) {
        Wv2_PumpSlice(32);
        Sleep(1);
    }

    int ok = (ch->done && SUCCEEDED(ch->hr) && view->webview != NULL);
    CtrlHandler_Release((ICoreWebView2CreateCoreWebView2ControllerCompletedHandler*)ch);

    if (!ok) {
        Wv2_Free(view);
        return 0;
    }
    return (uint64_t)(uintptr_t)view;
}

AVIS_WV2_API int AVIS_CALL AvisWv2_InitHeadlessW(const wchar_t* wUserDataDir, const wchar_t* wExtraArgs) {
    if (g_pEnv) return 1;

    if (!g_comInit && SUCCEEDED(CoInitializeEx(NULL, COINIT_APARTMENTTHREADED))) {
        g_comInit = 1;
    }

    const wchar_t* baseArgs =
        L"--disable-features=BlockInsecurePrivateNetworkRequests,"
        L"PrivateNetworkAccessSendPreflights,"
        L"PrivateNetworkAccessRespectPreflightResults,"
        L"IsolateOrigins,site-per-process "
        L"--allow-insecure-localhost "
        L"--ignore-certificate-errors "
        L"--disable-web-security "
        L"--disable-site-isolation-trials "
        L"--disable-http2 "
        L"--disable-background-networking "
        L"--disable-renderer-backgrounding "
        L"--disable-background-timer-throttling "
        L"--autoplay-policy=no-user-gesture-required";

    wchar_t* fullArgs = (wchar_t*)Wv2_Alloc(4096 * sizeof(wchar_t));
    if (fullArgs) {
        lstrcpyW(fullArgs, baseArgs);
        if (wExtraArgs && wExtraArgs[0]) {
            lstrcatW(fullArgs, L" ");
            lstrcpynW(fullArgs + lstrlenW(fullArgs), wExtraArgs, 4095 - lstrlenW(fullArgs));
        }
        SetEnvironmentVariableW(L"WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS", fullArgs);
        Wv2_Free(fullArgs);
    }

    ENV_HANDLER* eh = (ENV_HANDLER*)Wv2_Alloc(sizeof(ENV_HANDLER));
    if (!eh) return 0;
    eh->lpVtbl   = &g_envHandlerVtbl;
    eh->refCount = 1;

    HRESULT hrCall = CreateCoreWebView2EnvironmentWithOptions(
        NULL,
        (wUserDataDir && wUserDataDir[0]) ? wUserDataDir : NULL,
        NULL,
        (ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler*)eh
    );
    if (FAILED(hrCall)) {
        EnvHandler_Release((ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler*)eh);
        return 0;
    }

    ULONGLONG start = GetTickCount64();
    while (!eh->done && (GetTickCount64() - start) < 12000ULL) {
        Wv2_PumpSlice(32);
        Sleep(1);
    }

    int ok = (eh->done && SUCCEEDED(eh->hr) && g_pEnv != NULL);
    EnvHandler_Release((ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler*)eh);
    return ok ? 1 : 0;
}

AVIS_WV2_API int AVIS_CALL AvisWv2_InitHeadlessA(const char* utf8UserDataDir, const char* utf8ExtraArgs) {
    wchar_t* wDir  = Wv2_ToWide(utf8UserDataDir);
    wchar_t* wArgs = Wv2_ToWide(utf8ExtraArgs);
    int ok = AvisWv2_InitHeadlessW(wDir, wArgs);
    Wv2_Free(wArgs);
    Wv2_Free(wDir);
    return ok;
}

AVIS_WV2_API void AVIS_CALL AvisWv2_Shutdown(void) {
    if (g_pEnv) {
        ICoreWebView2Environment_Release(g_pEnv);
        g_pEnv = NULL;
    }
    if (g_comInit) {
        CoUninitialize();
        g_comInit = 0;
    }
}

AVIS_WV2_API int AVIS_CALL AvisWv2_IsReady(void) {
    return (g_pEnv != NULL) ? 1 : 0;
}

AVIS_WV2_API void AVIS_CALL AvisWv2_PumpEvents(int maxIterations) {
Wv2_PumpSlice((maxIterations > 0) ? maxIterations : 64);
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
(void)lpvReserved;
if (fdwReason == DLL_PROCESS_ATTACH) {
DisableThreadLibraryCalls(hinstDLL);
} else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
AvisWv2_Shutdown();
}
return TRUE;
}