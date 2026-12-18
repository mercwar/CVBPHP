#ifndef AVIS_WV2_EXPORTS
#define AVIS_WV2_EXPORTS
#endif
#define CINTERFACE
#define COBJMACROS
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <objbase.h>
#include "WebView2.h"
#include "avis_wv2.h"

#define WV2_INBOX_CAP 128

typedef struct _WV2_VIEW {
    HWND                      hostHwnd;
    int                       isHeadless;
    ICoreWebView2Controller*  controller;
    ICoreWebView2*            webview;
    EventRegistrationToken    msgToken;
    wchar_t*                  inbox[WV2_INBOX_CAP];
    int                       inHead;
    int                       inTail;
    int                       inCount;
} WV2_VIEW;

static ICoreWebView2Environment* g_pEnv    = NULL;
static int                       g_comInit = 0;

static void* Wv2_Alloc(size_t bytes) {
    return HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, bytes);
}

static void Wv2_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

static wchar_t* Wv2_ToWide(const char* utf8) {
    if (!utf8 || !utf8[0]) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)Wv2_Alloc((size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

static int Wv2_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

static void Wv2_PumpSlice(int maxIterations) {
    MSG msg;
    int count = 0;
    while (count < maxIterations && PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) {
        TranslateMessage(&msg);
        DispatchMessageW(&msg);
        count++;
    }
}

/* --- COM Handler: Environment Created --- */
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

/* --- COM Handler: WebMessageReceived --- */
typedef struct _MSG_HANDLER {
    ICoreWebView2WebMessageReceivedEventHandlerVtbl* lpVtbl;
    volatile LONG refCount;
    WV2_VIEW*     view;
} MSG_HANDLER;

static HRESULT STDMETHODCALLTYPE MsgHandler_QueryInterface(ICoreWebView2WebMessageReceivedEventHandler* This, REFIID riid, void** ppv) {
    if (!ppv) return E_POINTER;
    if (IsEqualIID(riid, &IID_IUnknown) || IsEqualIID(riid, &IID_ICoreWebView2WebMessageReceivedEventHandler)) {
        *ppv = This;
        InterlockedIncrement(&((MSG_HANDLER*)This)->refCount);
        return S_OK;
    }
    *ppv = NULL;
    return E_NOINTERFACE;
}
static ULONG STDMETHODCALLTYPE MsgHandler_AddRef(ICoreWebView2WebMessageReceivedEventHandler* This) {
    return (ULONG)InterlockedIncrement(&((MSG_HANDLER*)This)->refCount);
}
static ULONG STDMETHODCALLTYPE MsgHandler_Release(ICoreWebView2WebMessageReceivedEventHandler* This) {
    ULONG r = (ULONG)InterlockedDecrement(&((MSG_HANDLER*)This)->refCount);
    if (r == 0) Wv2_Free(This);
    return r;
}
static HRESULT STDMETHODCALLTYPE MsgHandler_Invoke(ICoreWebView2WebMessageReceivedEventHandler* This, ICoreWebView2* sender, ICoreWebView2WebMessageReceivedEventArgs* args) {
    (void)sender;
    WV2_VIEW* v = ((MSG_HANDLER*)This)->view;
    if (!v || !args) return S_OK;
    LPWSTR raw = NULL;
    if (SUCCEEDED(ICoreWebView2WebMessageReceivedEventArgs_get_WebMessageAsJson(args, &raw)) && raw) {
        if (v->inCount < WV2_INBOX_CAP) {
            int len = lstrlenW(raw);
            wchar_t* copy = (wchar_t*)Wv2_Alloc((size_t)(len + 1) * sizeof(wchar_t));
            if (copy) {
                lstrcpyW(copy, raw);
                v->inbox[v->inTail] = copy;
                v->inTail = (v->inTail + 1) % WV2_INBOX_CAP;
                v->inCount++;
            }
        }
        CoTaskMemFree(raw);
    }
    return S_OK;
}
static ICoreWebView2WebMessageReceivedEventHandlerVtbl g_msgHandlerVtbl = {
    MsgHandler_QueryInterface, MsgHandler_AddRef, MsgHandler_Release, MsgHandler_Invoke
};

/* --- COM Handler: Controller Created --- */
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

            MSG_HANDLER* mh = (MSG_HANDLER*)Wv2_Alloc(sizeof(MSG_HANDLER));
            if (mh) {
                mh->lpVtbl   = &g_msgHandlerVtbl;
                mh->refCount = 1;
                mh->view     = h->view;
                ICoreWebView2_add_WebMessageReceived(h->view->webview, (ICoreWebView2WebMessageReceivedEventHandler*)mh, &h->view->msgToken);
                MsgHandler_Release((ICoreWebView2WebMessageReceivedEventHandler*)mh);
            }
        }
    }
    h->done = 1;
    return S_OK;
}
static ICoreWebView2CreateCoreWebView2ControllerCompletedHandlerVtbl g_ctrlHandlerVtbl = {
    CtrlHandler_QueryInterface, CtrlHandler_AddRef, CtrlHandler_Release, CtrlHandler_Invoke
};

/* --- COM Handler: ExecuteScript --- */
typedef struct _JS_HANDLER {
    ICoreWebView2ExecuteScriptCompletedHandlerVtbl* lpVtbl;
    volatile LONG refCount;
    volatile int  done;
    HRESULT       hr;
    wchar_t*      resultJson;
} JS_HANDLER;

static HRESULT STDMETHODCALLTYPE JsHandler_QueryInterface(ICoreWebView2ExecuteScriptCompletedHandler* This, REFIID riid, void** ppv) {
    if (!ppv) return E_POINTER;
    if (IsEqualIID(riid, &IID_IUnknown) || IsEqualIID(riid, &IID_ICoreWebView2ExecuteScriptCompletedHandler)) {
        *ppv = This;
        InterlockedIncrement(&((JS_HANDLER*)This)->refCount);
        return S_OK;
    }
    *ppv = NULL;
    return E_NOINTERFACE;
}
static ULONG STDMETHODCALLTYPE JsHandler_AddRef(ICoreWebView2ExecuteScriptCompletedHandler* This) {
    return (ULONG)InterlockedIncrement(&((JS_HANDLER*)This)->refCount);
}
static ULONG STDMETHODCALLTYPE JsHandler_Release(ICoreWebView2ExecuteScriptCompletedHandler* This) {
    ULONG r = (ULONG)InterlockedDecrement(&((JS_HANDLER*)This)->refCount);
    if (r == 0) {
        JS_HANDLER* h = (JS_HANDLER*)This;
if (h->resultJson) Wv2_Free(h->resultJson);
Wv2_Free(h);
}
return r;
}
static HRESULT STDMETHODCALLTYPE JsHandler_Invoke(ICoreWebView2ExecuteScriptCompletedHandler* This, HRESULT errorCode, LPCWSTR resultObjectAsJson) {
JS_HANDLER* h = (JS_HANDLER*)This;
h->hr = errorCode;
if (SUCCEEDED(errorCode) && resultObjectAsJson) {
int len = lstrlenW(resultObjectAsJson);
h->resultJson = (wchar_t*)Wv2_Alloc((size_t)(len + 1) * sizeof(wchar_t));
if (h->resultJson) lstrcpyW(h->resultJson, resultObjectAsJson);
}
h->done = 1;
return S_OK;
}
static ICoreWebView2ExecuteScriptCompletedHandlerVtbl g_jsHandlerVtbl = {
JsHandler_QueryInterface, JsHandler_AddRef, JsHandler_Release, JsHandler_Invoke
};
/* Exported Bridge Used by avis_wv2_head.dll /
AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateViewOnHost(void hostHwnd, int isHeadless, int x, int y, int w, int h) {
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
AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateHeadless(void) {
if (!g_pEnv && !AvisWv2_InitHeadlessW(NULL, NULL)) return 0;
HWND msgHost = CreateWindowExW(0, L"STATIC", L"AvisWv2Headless", 0, 0, 0, 1, 1, HWND_MESSAGE, NULL, GetModuleHandleW(NULL), NULL);
if (!msgHost) return 0;
uint64_t h = AvisWv2_CreateViewOnHost(msgHost, 1, 0, 0, 1, 1);
if (!h) DestroyWindow(msgHost);
return h;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Close(uint64_t hView) {
if (!hView) return 0;
WV2_VIEW* view = (WV2_VIEW*)(uintptr_t)hView;
if (view->webview) {
ICoreWebView2_remove_WebMessageReceived(view->webview, view->msgToken);
ICoreWebView2_Release(view->webview);
}
if (view->controller) {
ICoreWebView2Controller_Close(view->controller);
ICoreWebView2Controller_Release(view->controller);
}
for (int i = 0; i < WV2_INBOX_CAP; i++) {
if (view->inbox[i]) Wv2_Free(view->inbox[i]);
}
if (view->isHeadless && view->hostHwnd && IsWindow(view->hostHwnd)) {
DestroyWindow(view->hostHwnd);
}
Wv2_Free(view);
return 1;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_NavigateW(uint64_t hView, const wchar_t* wUrl) {
if (!hView || !wUrl || !wUrl[0]) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
return (v->webview && SUCCEEDED(ICoreWebView2_Navigate(v->webview, wUrl))) ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_NavigateA(uint64_t hView, const char* utf8Url) {
wchar_t* wUrl = Wv2_ToWide(utf8Url);
int ok = AvisWv2_NavigateW(hView, wUrl);
Wv2_Free(wUrl);
return ok;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_SetHtmlW(uint64_t hView, const wchar_t* wHtml) {
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
return (v->webview && SUCCEEDED(ICoreWebView2_NavigateToString(v->webview, wHtml ? wHtml : L""))) ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_SetHtmlA(uint64_t hView, const char* utf8Html) {
wchar_t* wHtml = Wv2_ToWide(utf8Html);
int ok = AvisWv2_SetHtmlW(hView, wHtml);
Wv2_Free(wHtml);
return ok;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Reload(uint64_t hView) {
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
return (v->webview && SUCCEEDED(ICoreWebView2_Reload(v->webview))) ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_Stop(uint64_t hView) {
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
return (v->webview && SUCCEEDED(ICoreWebView2_Stop(v->webview))) ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetUrlW(uint64_t hView, wchar_t* outBuf, int maxChars) {
if (!outBuf || maxChars <= 0) return 0;
outBuf[0] = L'\0';
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
LPWSTR uri = NULL;
if (!v->webview || FAILED(ICoreWebView2_get_Source(v->webview, &uri)) || !uri) return 0;
lstrcpynW(outBuf, uri, maxChars);
CoTaskMemFree(uri);
return lstrlenW(outBuf);
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetUrlA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
wchar_t wTmp[2048] = {0};
if (AvisWv2_GetUrlW(hView, wTmp, 2048) <= 0) {
if (outUtf8Buf && maxBytes > 0) outUtf8Buf[0] = '\0';
return 0;
}
return Wv2_ToUtf8(wTmp, outUtf8Buf, maxBytes);
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetTitleW(uint64_t hView, wchar_t* outBuf, int maxChars) {
if (!outBuf || maxChars <= 0) return 0;
outBuf[0] = L'\0';
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
LPWSTR title = NULL;
if (!v->webview || FAILED(ICoreWebView2_get_DocumentTitle(v->webview, &title)) || !title) return 0;
lstrcpynW(outBuf, title, maxChars);
CoTaskMemFree(title);
return lstrlenW(outBuf);
}
AVIS_WV2_API int AVIS_CALL AvisWv2_GetTitleA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
wchar_t wTmp[512] = {0};
if (AvisWv2_GetTitleW(hView, wTmp, 512) <= 0) {
if (outUtf8Buf && maxBytes > 0) outUtf8Buf[0] = '\0';
return 0;
}
return Wv2_ToUtf8(wTmp, outUtf8Buf, maxBytes);
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ExecScriptW(uint64_t hView, const wchar_t* wJsCode, wchar_t* outResultBuf, int maxChars, int timeoutMs) {
if (outResultBuf && maxChars > 0) outResultBuf[0] = L'\0';
if (!hView || !wJsCode || !wJsCode[0]) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
if (!v->webview) return 0;
JS_HANDLER* jh = (JS_HANDLER*)Wv2_Alloc(sizeof(JS_HANDLER));
if (!jh) return 0;
jh->lpVtbl   = &g_jsHandlerVtbl;
jh->refCount = 1;
HRESULT hrCall = ICoreWebView2_ExecuteScript(v->webview, wJsCode, (ICoreWebView2ExecuteScriptCompletedHandler*)jh);
if (FAILED(hrCall)) {
JsHandler_Release((ICoreWebView2ExecuteScriptCompletedHandler*)jh);
return 0;
}
if (timeoutMs <= 0) {
JsHandler_Release((ICoreWebView2ExecuteScriptCompletedHandler*)jh);
return 1;
}
ULONGLONG start = GetTickCount64();
while (!jh->done && (GetTickCount64() - start) < (ULONGLONG)timeoutMs) {
Wv2_PumpSlice(32);
Sleep(1);
}
int ok = (jh->done && SUCCEEDED(jh->hr));
if (ok && jh->resultJson && outResultBuf && maxChars > 0) {
lstrcpynW(outResultBuf, jh->resultJson, maxChars);
}
JsHandler_Release((ICoreWebView2ExecuteScriptCompletedHandler*)jh);
return ok ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_ExecScriptA(uint64_t hView, const char* utf8JsCode, char* outUtf8ResultBuf, int maxBytes, int timeoutMs) {
if (outUtf8ResultBuf && maxBytes > 0) outUtf8ResultBuf[0] = '\0';
wchar_t* wJs = Wv2_ToWide(utf8JsCode);
if (!wJs) return 0;
if (timeoutMs <= 0) {
int ok = AvisWv2_ExecScriptW(hView, wJs, NULL, 0, 0);
Wv2_Free(wJs);
return ok;
}
wchar_t* wRes = (wchar_t*)Wv2_Alloc((size_t)maxBytes * sizeof(wchar_t));
int ok = AvisWv2_ExecScriptW(hView, wJs, wRes, maxBytes, timeoutMs);
if (ok && wRes && outUtf8ResultBuf && maxBytes > 0) {
Wv2_ToUtf8(wRes, outUtf8ResultBuf, maxBytes);
}
Wv2_Free(wRes);
Wv2_Free(wJs);
return ok;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PostMessageW(uint64_t hView, const wchar_t* wJsonOrText) {
if (!hView || !wJsonOrText) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
return (v->webview && SUCCEEDED(ICoreWebView2_PostWebMessageAsString(v->webview, wJsonOrText))) ? 1 : 0;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PostMessageA(uint64_t hView, const char* utf8JsonOrText) {
wchar_t* wMsg = Wv2_ToWide(utf8JsonOrText);
int ok = AvisWv2_PostMessageW(hView, wMsg);
Wv2_Free(wMsg);
return ok;
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PopMessageW(uint64_t hView, wchar_t* outBuf, int maxChars) {
if (!outBuf || maxChars <= 0) return 0;
outBuf[0] = L'\0';
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
if (v->inCount <= 0) return 0;
wchar_t* msg = v->inbox[v->inHead];
v->inbox[v->inHead] = NULL;
v->inHead = (v->inHead + 1) % WV2_INBOX_CAP;
v->inCount--;
if (msg) {
lstrcpynW(outBuf, msg, maxChars);
Wv2_Free(msg);
}
return lstrlenW(outBuf);
}
AVIS_WV2_API int AVIS_CALL AvisWv2_PopMessageA(uint64_t hView, char* outUtf8Buf, int maxBytes) {
if (!outUtf8Buf || maxBytes <= 0) return 0;
outUtf8Buf[0] = '\0';
if (!hView) return 0;
WV2_VIEW* v = (WV2_VIEW*)(uintptr_t)hView;
if (v->inCount <= 0) return 0;
wchar_t* msg = v->inbox[v->inHead];
v->inbox[v->inHead] = NULL;
v->inHead = (v->inHead + 1) % WV2_INBOX_CAP;
v->inCount--;
int len = 0;
if (msg) {
len = Wv2_ToUtf8(msg, outUtf8Buf, maxBytes);
Wv2_Free(msg);
}
return len;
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