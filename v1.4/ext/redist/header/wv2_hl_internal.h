#ifndef WV2_HL_INTERNAL_H
#define WV2_HL_INTERNAL_H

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

extern ICoreWebView2Environment* g_pEnv;

void*    Wv2_Alloc(size_t bytes);
void     Wv2_Free(void* p);
wchar_t* Wv2_ToWide(const char* utf8);
int      Wv2_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);
void     Wv2_PumpSlice(int maxIterations);

void     Wv2_AttachMessageListener(WV2_VIEW* view);

#endif /* WV2_HL_INTERNAL_H */
