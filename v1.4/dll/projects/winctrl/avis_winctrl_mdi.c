#ifndef AVIS_WINCTRL_EXPORTS
#define AVIS_WINCTRL_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <commctrl.h>
#include "avis_winctrl.h"

#define WC_AVIS_FRAME L"AvisWinCtrlMdiFrame"
#define WC_AVIS_CHILD L"AvisWinCtrlMdiChild"
#define WC_AVIS_TOOL  L"AvisWinCtrlWindow"

#define CMD_QUEUE_CAP 128

typedef struct _CMD_EVENT {
    HWND hWnd;
    int  ctrlId;
    int  notifyCode;
} CMD_EVENT;

static int       g_inited      = 0;
static HFONT     g_uiFont      = NULL;
static HBRUSH    g_darkBrush   = NULL;
static HBRUSH    g_lightBrush  = NULL;
static CMD_EVENT g_cmdQueue[CMD_QUEUE_CAP];
static int       g_cmdHead     = 0;
static int       g_cmdTail     = 0;
static int       g_cmdCount    = 0;

HFONT WinCtrl_GetUiFont(void) {
    if (!g_uiFont) {
        g_uiFont = CreateFontW(
            -13, 0, 0, 0, FW_NORMAL, FALSE, FALSE, FALSE,
            DEFAULT_CHARSET, OUT_DEFAULT_PRECIS, CLIP_DEFAULT_PRECIS,
            CLEARTYPE_QUALITY, DEFAULT_PITCH | FF_SWISS, L"Segoe UI"
        );
    }
    return g_uiFont;
}

wchar_t* WinCtrl_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void WinCtrl_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

int WinCtrl_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

static void PushCmdEvent(HWND hWnd, int ctrlId, int notifyCode) {
    if (g_cmdCount >= CMD_QUEUE_CAP) {
        g_cmdHead = (g_cmdHead + 1) % CMD_QUEUE_CAP;
        g_cmdCount--;
    }
    g_cmdQueue[g_cmdTail].hWnd       = hWnd;
    g_cmdQueue[g_cmdTail].ctrlId     = ctrlId;
    g_cmdQueue[g_cmdTail].notifyCode = notifyCode;
    g_cmdTail = (g_cmdTail + 1) % CMD_QUEUE_CAP;
    g_cmdCount++;
}

static LRESULT CALLBACK MdiFrameWndProc(HWND hwnd, UINT uMsg, WPARAM wParam, LPARAM lParam) {
    HWND hMdiClient = (HWND)GetWindowLongPtrW(hwnd, GWLP_USERDATA);

    switch (uMsg) {
        case WM_COMMAND:
            PushCmdEvent(hwnd, (int)LOWORD(wParam), (int)HIWORD(wParam));
            if (hMdiClient) return DefFrameProcW(hwnd, hMdiClient, uMsg, wParam, lParam);
            break;

        case WM_NOTIFY: {
            NMHDR* nm = (NMHDR*)lParam;
            if (nm) PushCmdEvent(hwnd, (int)nm->idFrom, (int)nm->code);
            break;
        }

        case WM_CLOSE:
            PushCmdEvent(hwnd, 0, WM_CLOSE);
            DestroyWindow(hwnd);
            return 0;

        case WM_DESTROY:
            PostQuitMessage(0);
            return 0;
    }

    if (hMdiClient) {
        return DefFrameProcW(hwnd, hMdiClient, uMsg, wParam, lParam);
    }
    return DefWindowProcW(hwnd, uMsg, wParam, lParam);
}

static LRESULT CALLBACK MdiChildWndProc(HWND hwnd, UINT uMsg, WPARAM wParam, LPARAM lParam) {
    switch (uMsg) {
        case WM_COMMAND:
            PushCmdEvent(hwnd, (int)LOWORD(wParam), (int)HIWORD(wParam));
            break;

        case WM_NOTIFY: {
            NMHDR* nm = (NMHDR*)lParam;
            if (nm) PushCmdEvent(hwnd, (int)nm->idFrom, (int)nm->code);
            break;
        }

        case WM_CLOSE:
            PushCmdEvent(hwnd, 0, WM_CLOSE);
            break;
    }
    return DefMDIChildProcW(hwnd, uMsg, wParam, lParam);
}

static LRESULT CALLBACK ToolWndProc(HWND hwnd, UINT uMsg, WPARAM wParam, LPARAM lParam) {
    switch (uMsg) {
        case WM_COMMAND:
            PushCmdEvent(hwnd, (int)LOWORD(wParam), (int)HIWORD(wParam));
            break;

        case WM_NOTIFY: {
            NMHDR* nm = (NMHDR*)lParam;
            if (nm) PushCmdEvent(hwnd, (int)nm->idFrom, (int)nm->code);
            break;
        }

        case WM_CLOSE:
            PushCmdEvent(hwnd, 0, WM_CLOSE);
            DestroyWindow(hwnd);
            return 0;
    }
    return DefWindowProcW(hwnd, uMsg, wParam, lParam);
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_Init(void) {
    if (g_inited) return 1;

    INITCOMMONCONTROLSEX icc;
    icc.dwSize = sizeof(icc);
    icc.dwICC  = ICC_WIN95_CLASSES | ICC_BAR_CLASSES | ICC_COOL_CLASSES |
                 ICC_DATE_CLASSES | ICC_INTERNET_CLASSES | ICC_LINK_CLASS |
                 ICC_LISTVIEW_CLASSES | ICC_PROGRESS_CLASS | ICC_TAB_CLASSES |
                 ICC_TREEVIEW_CLASSES | ICC_UPDOWN_CLASS;
    InitCommonControlsEx(&icc);

    WinCtrl_GetUiFont();
    g_darkBrush  = CreateSolidBrush(RGB(26, 30, 38));
    g_lightBrush = CreateSolidBrush(RGB(242, 244, 248));

    HINSTANCE hInst = GetModuleHandleW(NULL);
    WNDCLASSEXW wc;

    ZeroMemory(&wc, sizeof(wc));
    wc.cbSize        = sizeof(wc);
    wc.style         = CS_HREDRAW | CS_VREDRAW;
    wc.lpfnWndProc   = MdiFrameWndProc;
    wc.hInstance     = hInst;
    wc.hCursor       = LoadCursorW(NULL, IDC_ARROW);
    wc.hIcon         = LoadIconW(NULL, IDI_APPLICATION);
    wc.hbrBackground = g_darkBrush;
    wc.lpszClassName = WC_AVIS_FRAME;
    RegisterClassExW(&wc);

    ZeroMemory(&wc, sizeof(wc));
    wc.cbSize        = sizeof(wc);
    wc.style         = CS_HREDRAW | CS_VREDRAW;
    wc.lpfnWndProc   = MdiChildWndProc;
    wc.hInstance     = hInst;
    wc.hCursor       = LoadCursorW(NULL, IDC_ARROW);
    wc.hIcon         = LoadIconW(NULL, IDI_APPLICATION);
    wc.hbrBackground = g_darkBrush;
    wc.lpszClassName = WC_AVIS_CHILD;
    RegisterClassExW(&wc);

    ZeroMemory(&wc, sizeof(wc));
    wc.cbSize        = sizeof(wc);
    wc.style         = CS_HREDRAW | CS_VREDRAW;
    wc.lpfnWndProc   = ToolWndProc;
    wc.hInstance     = hInst;
    wc.hCursor       = LoadCursorW(NULL, IDC_ARROW);
    wc.hbrBackground = g_lightBrush;
    wc.lpszClassName = WC_AVIS_TOOL;
    RegisterClassExW(&wc);

    g_inited = 1;
    return 1;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateWindowW(void* hParent, int ctrlId, const wchar_t* wTitle, int x, int y, int w, int h, uint32_t style, uint32_t exStyle) {
    AvisWinCtrl_Init();
    DWORD winStyle = style ? (DWORD)style : (hParent ? (WS_CHILD | WS_VISIBLE | WS_CLIPCHILDREN | WS_CLIPSIBLINGS) : (WS_OVERLAPPEDWINDOW | WS_VISIBLE | WS_CLIPCHILDREN));
    HWND hwnd = CreateWindowExW(
        (DWORD)exStyle,
        WC_AVIS_TOOL,
        wTitle ? wTitle : L"",
        winStyle,
        x, y,
        (w > 0) ? w : 640,
        (h > 0) ? h : 480,
        (HWND)hParent,
        (HMENU)(INT_PTR)ctrlId,
        GetModuleHandleW(NULL),
        NULL
    );
    if (hwnd && g_uiFont) SendMessageW(hwnd, WM_SETFONT, (WPARAM)g_uiFont, TRUE);
    return (void*)hwnd;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateWindowA(void* hParent, int ctrlId, const char* utf8Title, int x, int y, int w, int h, uint32_t style, uint32_t exStyle) {
    wchar_t* wTitle = WinCtrl_ToWide(utf8Title);
    void* res = AvisWinCtrl_CreateWindowW(hParent, ctrlId, wTitle, x, y, w, h, style, exStyle);
    WinCtrl_Free(wTitle);
    return res;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiFrameW(const wchar_t* wTitle, int x, int y, int w, int h, void* hMenu, int darkTheme) {
    AvisWinCtrl_Init();
    HWND hwnd = CreateWindowExW(
        0,
        WC_AVIS_FRAME,
        wTitle ? wTitle : L"CVBPHP MDI Workspace",
        WS_OVERLAPPEDWINDOW | WS_VISIBLE | WS_CLIPCHILDREN,
        x, y,
        (w > 0) ? w : 1200,
        (h > 0) ? h : 800,
        NULL,
        (HMENU)hMenu,
        GetModuleHandleW(NULL),
        NULL
    );
    if (hwnd) {
        SetClassLongPtrW(hwnd, GCLP_HBRBACKGROUND, (LONG_PTR)(darkTheme ? g_darkBrush : g_lightBrush));
        if (g_uiFont) SendMessageW(hwnd, WM_SETFONT, (WPARAM)g_uiFont, TRUE);
    }
    return (void*)hwnd;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiFrameA(const char* utf8Title, int x, int y, int w, int h, void* hMenu, int darkTheme) {
    wchar_t* wTitle = WinCtrl_ToWide(utf8Title);
    void* res = AvisWinCtrl_CreateMdiFrameW(wTitle, x, y, w, h, hMenu, darkTheme);
    WinCtrl_Free(wTitle);
    return res;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiClient(void* hMdiFrame, void* hWindowSubMenu, int firstChildId, int x, int y, int w, int h) {
    AvisWinCtrl_Init();
    HWND hFrame = (HWND)hMdiFrame;
    if (!hFrame || !IsWindow(hFrame)) return NULL;

    RECT rc;
    GetClientRect(hFrame, &rc);
    int cw = (w > 0) ? w : (rc.right - rc.left);
    int ch = (h > 0) ? h : (rc.bottom - rc.top);

    CLIENTCREATESTRUCT ccs;
    ccs.hWindowMenu  = (HMENU)hWindowSubMenu;
    ccs.idFirstChild = (UINT)((firstChildId > 0) ? firstChildId : 5000);

    HWND hClient = CreateWindowExW(
        WS_EX_CLIENTEDGE,
        L"MDICLIENT",
        NULL,
        WS_CHILD | WS_CLIPCHILDREN | WS_VSCROLL | WS_HSCROLL | WS_VISIBLE,
        x, y, cw, ch,
        hFrame,
        (HMENU)0xCAC,
        GetModuleHandleW(NULL),
        (LPVOID)&ccs
    );
    if (hClient) {
        SetWindowLongPtrW(hFrame, GWLP_USERDATA, (LONG_PTR)hClient);
    }
    return (void*)hClient;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiChildW(void* hMdiClient, const wchar_t* wTitle, int x, int y, int w, int h, int darkTheme) {
    AvisWinCtrl_Init();
    HWND hClient = (HWND)hMdiClient;
    if (!hClient || !IsWindow(hClient)) return NULL;

    MDICREATESTRUCTW mcs;
    ZeroMemory(&mcs, sizeof(mcs));
    mcs.szClass = WC_AVIS_CHILD;
    mcs.szTitle = wTitle ? wTitle : L"Child Form";
    mcs.hOwner  = GetModuleHandleW(NULL);
    mcs.x       = (x >= 0) ? x : CW_USEDEFAULT;
    mcs.y       = (y >= 0) ? y : CW_USEDEFAULT;
    mcs.cx      = (w > 0) ? w : 640;
    mcs.cy      = (h > 0) ? h : 440;
    mcs.style   = WS_CHILD | WS_VISIBLE | WS_OVERLAPPEDWINDOW | WS_CLIPCHILDREN;

HWND hChild = (HWND)SendMessageW(hClient, WM_MDICREATE, 0, (LPARAM)&mcs);
if (hChild) {
SetClassLongPtrW(hChild, GCLP_HBRBACKGROUND, (LONG_PTR)(darkTheme ? g_darkBrush : g_lightBrush));
if (g_uiFont) SendMessageW(hChild, WM_SETFONT, (WPARAM)g_uiFont, TRUE);
}
return (void*)hChild;
}
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiChildA(void* hMdiClient, const char* utf8Title, int x, int y, int w, int h, int darkTheme) {
wchar_t* wTitle = WinCtrl_ToWide(utf8Title);
void* res = AvisWinCtrl_CreateMdiChildW(hMdiClient, wTitle, x, y, w, h, darkTheme);
WinCtrl_Free(wTitle);
return res;
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_MdiCascade(void* hMdiClient) {
if (hMdiClient && IsWindow((HWND)hMdiClient)) SendMessageW((HWND)hMdiClient, WM_MDICASCADE, 0, 0);
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_MdiTile(void* hMdiClient, int horizontal) {
if (hMdiClient && IsWindow((HWND)hMdiClient)) {
SendMessageW((HWND)hMdiClient, WM_MDITILE, horizontal ? MDITILE_HORIZONTAL : MDITILE_VERTICAL, 0);
}
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_MdiArrangeIcons(void* hMdiClient) {
if (hMdiClient && IsWindow((HWND)hMdiClient)) SendMessageW((HWND)hMdiClient, WM_MDIICONARRANGE, 0, 0);
}
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_MdiGetActive(void* hMdiClient) {
if (!hMdiClient || !IsWindow((HWND)hMdiClient)) return NULL;
return (void*)SendMessageW((HWND)hMdiClient, WM_MDIGETACTIVE, 0, 0);
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_MdiActivate(void* hMdiClient, void* hMdiChild) {
if (hMdiClient && IsWindow((HWND)hMdiClient) && hMdiChild) {
SendMessageW((HWND)hMdiClient, WM_MDIACTIVATE, (WPARAM)hMdiChild, 0);
}
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_MdiCloseChild(void* hMdiClient, void* hMdiChild) {
if (hMdiClient && IsWindow((HWND)hMdiClient) && hMdiChild) {
SendMessageW((HWND)hMdiClient, WM_MDIDESTROY, (WPARAM)hMdiChild, 0);
}
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_PumpMessages(void* hMdiClient, int maxMessages) {
MSG msg;
int limit = (maxMessages > 0) ? maxMessages : 64;
int count = 0;
HWND hClient = (HWND)hMdiClient;
while (count < limit && PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) {
if (msg.message == WM_QUIT) return -1;
if (hClient && TranslateMDISysAccel(hClient, &msg)) {
count++;
continue;
}
HWND hActive = GetActiveWindow();
if (hActive && IsDialogMessageW(hActive, &msg)) {
count++;
continue;
}
TranslateMessage(&msg);
DispatchMessageW(&msg);
count++;
}
return count;
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_PopLastCommand(void* hWnd, int* outCtrlId, int* outNotifyCode) {
if (outCtrlId) *outCtrlId = 0;
if (outNotifyCode) *outNotifyCode = 0;
if (g_cmdCount <= 0) return 0;
if (hWnd) {
int scanned = 0;
while (scanned < g_cmdCount) {
int idx = (g_cmdHead + scanned) % CMD_QUEUE_CAP;
if (g_cmdQueue[idx].hWnd == (HWND)hWnd) {
if (outCtrlId) *outCtrlId = g_cmdQueue[idx].ctrlId;
if (outNotifyCode) *outNotifyCode = g_cmdQueue[idx].notifyCode;
for (int k = scanned; k < g_cmdCount - 1; k++) {
int dst = (g_cmdHead + k) % CMD_QUEUE_CAP;
int src = (g_cmdHead + k + 1) % CMD_QUEUE_CAP;
g_cmdQueue[dst] = g_cmdQueue[src];
}
g_cmdTail = (g_cmdTail - 1 + CMD_QUEUE_CAP) % CMD_QUEUE_CAP;
g_cmdCount--;
return 1;
}
scanned++;
}
return 0;
}
if (outCtrlId) *outCtrlId = g_cmdQueue[g_cmdHead].ctrlId;
if (outNotifyCode) *outNotifyCode = g_cmdQueue[g_cmdHead].notifyCode;
g_cmdHead = (g_cmdHead + 1) % CMD_QUEUE_CAP;
g_cmdCount--;
return 1;
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
(void)lpvReserved;
if (fdwReason == DLL_PROCESS_ATTACH) {
DisableThreadLibraryCalls(hinstDLL);
} else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
if (g_uiFont)     { DeleteObject(g_uiFont);     g_uiFont = NULL; }
if (g_darkBrush)  { DeleteObject(g_darkBrush);  g_darkBrush = NULL; }
if (g_lightBrush) { DeleteObject(g_lightBrush); g_lightBrush = NULL; }
}
return TRUE;
}