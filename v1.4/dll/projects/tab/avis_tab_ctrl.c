#ifndef AVIS_TAB_EXPORTS
#define AVIS_TAB_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <commctrl.h>
#include "avis_tab.h"

typedef struct _TAB_DOC_META {
    HWND    hEditorWnd;
    int     isDirty;
    wchar_t title[128];
    wchar_t filePath[512];
} TAB_DOC_META;

static HFONT g_hTabFont = NULL;
static int   g_ccInit   = 0;

TAB_DOC_META* TabDocs_GetMeta(HWND hTab, int index);
void          TabDocs_FreeAll(HWND hTab);

static void EnsureTabInit(void) {
    if (!g_ccInit) {
        INITCOMMONCONTROLSEX icc;
        icc.dwSize = sizeof(icc);
        icc.dwICC  = ICC_TAB_CLASSES;
        InitCommonControlsEx(&icc);
        g_ccInit = 1;
    }
    if (!g_hTabFont) {
        g_hTabFont = CreateFontW(
            -13, 0, 0, 0, FW_NORMAL, FALSE, FALSE, FALSE,
            DEFAULT_CHARSET, OUT_DEFAULT_PRECIS, CLIP_DEFAULT_PRECIS,
            CLEARTYPE_QUALITY, DEFAULT_PITCH | FF_SWISS, L"Segoe UI"
        );
    }
}

void TabCtrl_SyncActiveEditor(HWND hTab) {
    if (!hTab || !IsWindow(hTab)) return;
    int count = TabCtrl_GetItemCount(hTab);
    int sel   = TabCtrl_GetCurSel(hTab);

    int cx = 0, cy = 0, cw = 0, ch = 0;
    AvisTab_GetContentRect((void*)hTab, &cx, &cy, &cw, &ch);

    for (int i = 0; i < count; i++) {
        TAB_DOC_META* meta = TabDocs_GetMeta(hTab, i);
        if (!meta || !meta->hEditorWnd || !IsWindow(meta->hEditorWnd)) continue;

        if (i == sel) {
            SetWindowPos(meta->hEditorWnd, HWND_TOP, cx, cy, cw, ch, SWP_SHOWWINDOW);
            SetFocus(meta->hEditorWnd);
        } else {
            ShowWindow(meta->hEditorWnd, SW_HIDE);
        }
    }
}

AVIS_TAB_API void* AVIS_CALL AvisTab_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height) {
    EnsureTabInit();
    HWND hParent = (HWND)parentHwnd;
    HWND hTab = CreateWindowExW(
        0,
        WC_TABCONTROLW,
        L"",
        WS_CHILD | WS_VISIBLE | WS_CLIPSIBLINGS | WS_CLIPCHILDREN | TCS_TABS | TCS_SINGLELINE | TCS_FOCUSNEVER,
        x, y,
        (width > 0) ? width : 800,
        (height > 0) ? height : 540,
        hParent,
        (HMENU)(INT_PTR)controlId,
        GetModuleHandleW(NULL),
        NULL
    );
    if (!hTab) return NULL;
    if (g_hTabFont) SendMessageW(hTab, WM_SETFONT, (WPARAM)g_hTabFont, TRUE);
    return (void*)hTab;
}

AVIS_TAB_API void* AVIS_CALL AvisTab_CreateA(void* parentHwnd, int controlId, int x, int y, int width, int height) {
    return AvisTab_CreateW(parentHwnd, controlId, x, y, width, height);
}

AVIS_TAB_API int AVIS_CALL AvisTab_Destroy(void* hTab) {
    if (!hTab || !IsWindow((HWND)hTab)) return 0;
    TabDocs_FreeAll((HWND)hTab);
    return DestroyWindow((HWND)hTab) ? 1 : 0;
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetContentRect(void* hTab, int* outX, int* outY, int* outW, int* outH) {
    if (outX) *outX = 0;
    if (outY) *outY = 0;
    if (outW) *outW = 0;
    if (outH) *outH = 0;
    if (!hTab || !IsWindow((HWND)hTab)) return 0;

    HWND hwnd = (HWND)hTab;
    HWND hParent = GetParent(hwnd);
    RECT rc;
    GetWindowRect(hwnd, &rc);
    if (hParent) MapWindowPoints(HWND_DESKTOP, hParent, (LPPOINT)&rc, 2);

    SendMessageW(hwnd, TCM_ADJUSTRECT, FALSE, (LPARAM)&rc);

    int w = rc.right - rc.left;
    int h = rc.bottom - rc.top;
    if (outX) *outX = rc.left;
    if (outY) *outY = rc.top;
    if (outW) *outW = (w > 0) ? w : 0;
    if (outH) *outH = (h > 0) ? h : 0;
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_Resize(void* hTab, int x, int y, int width, int height) {
    if (!hTab || !IsWindow((HWND)hTab)) return 0;
    HWND hwnd = (HWND)hTab;
    MoveWindow(hwnd, x, y, width, height, TRUE);
    TabCtrl_SyncActiveEditor(hwnd);
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetCount(void* hTab) {
    if (!hTab || !IsWindow((HWND)hTab)) return 0;
    return TabCtrl_GetItemCount((HWND)hTab);
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetSelected(void* hTab) {
    if (!hTab || !IsWindow((HWND)hTab)) return -1;
    return TabCtrl_GetCurSel((HWND)hTab);
}

AVIS_TAB_API int AVIS_CALL AvisTab_Select(void* hTab, int tabIndex) {
    if (!hTab || !IsWindow((HWND)hTab)) return 0;
    HWND hwnd = (HWND)hTab;
    int count = TabCtrl_GetItemCount(hwnd);
    if (tabIndex < 0 || tabIndex >= count) return 0;
    TabCtrl_SetCurSel(hwnd, tabIndex);
    TabCtrl_SyncActiveEditor(hwnd);
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_HitTest(void* hTab, int clientX, int clientY) {
    if (!hTab || !IsWindow((HWND)hTab)) return -1;
    TCHITTESTINFO hti;
    hti.pt.x  = clientX;
    hti.pt.y  = clientY;
    hti.flags = 0;
    return TabCtrl_HitTest((HWND)hTab, &hti);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hTabFont) {
            DeleteObject(g_hTabFont);
            g_hTabFont = NULL;
        }
    }
    return TRUE;
}
