#include "wv2_hl_internal.h"

AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateHeadless(void) {
    if (!g_pEnv && !AvisWv2_InitHeadlessW(NULL, NULL)) return 0;
    HWND msgHost = CreateWindowExW(
        0, L"STATIC", L"AvisWv2Headless", 0,
        0, 0, 1, 1, HWND_MESSAGE, NULL, GetModuleHandleW(NULL), NULL
    );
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