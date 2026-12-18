#include "wv2_hl_internal.h"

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

void Wv2_AttachMessageListener(WV2_VIEW* view) {
    if (!view || !view->webview) return;
    MSG_HANDLER* mh = (MSG_HANDLER*)Wv2_Alloc(sizeof(MSG_HANDLER));
    if (!mh) return;
    mh->lpVtbl   = &g_msgHandlerVtbl;
    mh->refCount = 1;
    mh->view     = view;
    ICoreWebView2_add_WebMessageReceived(view->webview, (ICoreWebView2WebMessageReceivedEventHandler*)mh, &view->msgToken);
    MsgHandler_Release((ICoreWebView2WebMessageReceivedEventHandler*)mh);
}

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
