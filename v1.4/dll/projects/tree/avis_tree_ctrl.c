#ifndef AVIS_TREE_EXPORTS
#define AVIS_TREE_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <commctrl.h>
#include "avis_tree.h"

static HFONT g_hTreeFont = NULL;
static int   g_ccInit    = 0;

void TreeNodes_FreeSubtree(HWND hTree, HTREEITEM hItem);

static void EnsureTreeInit(void) {
    if (!g_ccInit) {
        INITCOMMONCONTROLSEX icc;
        icc.dwSize = sizeof(icc);
        icc.dwICC  = ICC_TREEVIEW_CLASSES;
        InitCommonControlsEx(&icc);
        g_ccInit = 1;
    }
    if (!g_hTreeFont) {
        g_hTreeFont = CreateFontW(
            -13, 0, 0, 0, FW_NORMAL, FALSE, FALSE, FALSE,
            DEFAULT_CHARSET, OUT_DEFAULT_PRECIS, CLIP_DEFAULT_PRECIS,
            CLEARTYPE_QUALITY, DEFAULT_PITCH | FF_SWISS, L"Segoe UI"
        );
    }
}

static void ShowTreeContextMenu(HWND hTree, POINT ptScreen) {
    HMENU hMenu = CreatePopupMenu();
    if (!hMenu) return;

    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_OPEN,       L"Open");
    AppendMenuW(hMenu, MF_SEPARATOR, 0, NULL);
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_NEW_FILE,   L"New File");
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_NEW_FOLDER, L"New Folder");
    AppendMenuW(hMenu, MF_SEPARATOR, 0, NULL);
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_RENAME,     L"Rename");
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_DELETE,     L"Delete");
    AppendMenuW(hMenu, MF_SEPARATOR, 0, NULL);
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_COPY_PATH,  L"Copy Path");
    AppendMenuW(hMenu, MF_STRING, AVIS_TREE_CMD_REFRESH,    L"Refresh");

    int cmd = TrackPopupMenu(hMenu, TPM_RETURNCMD | TPM_RIGHTBUTTON, ptScreen.x, ptScreen.y, 0, hTree, NULL);
    DestroyMenu(hMenu);

    if (cmd > 0) {
        HWND hParent = GetParent(hTree);
        if (hParent) {
            SendMessageW(hParent, WM_COMMAND, MAKEWPARAM((WORD)cmd, 0), (LPARAM)hTree);
        }
    }
}

static LRESULT CALLBACK TreeSubclassProc(HWND hwnd, UINT uMsg, WPARAM wParam, LPARAM lParam, UINT_PTR uIdSubclass, DWORD_PTR dwRefData) {
    (void)uIdSubclass;
    (void)dwRefData;

    if (uMsg == WM_RBUTTONDOWN) {
        TVHITTESTINFO ht;
        ZeroMemory(&ht, sizeof(ht));
        ht.pt.x = (int)(short)LOWORD(lParam);
        ht.pt.y = (int)(short)HIWORD(lParam);
        HTREEITEM hHit = TreeView_HitTest(hwnd, &ht);
        if (hHit) TreeView_SelectItem(hwnd, hHit);
        POINT pt = ht.pt;
        ClientToScreen(hwnd, &pt);
        ShowTreeContextMenu(hwnd, pt);
        return 0;
    }
    if (uMsg == WM_CONTEXTMENU) {
        POINT pt;
        pt.x = (int)(short)LOWORD(lParam);
        pt.y = (int)(short)HIWORD(lParam);
        if (pt.x == -1 && pt.y == -1) {
            HTREEITEM hSel = TreeView_GetSelection(hwnd);
            RECT rc;
            if (hSel && TreeView_GetItemRect(hwnd, hSel, &rc, TRUE)) {
                pt.x = rc.left + 8;
                pt.y = rc.bottom;
                ClientToScreen(hwnd, &pt);
            } else {
                GetCursorPos(&pt);
            }
        }
        ShowTreeContextMenu(hwnd, pt);
        return 0;
    }
    if (uMsg == WM_NCDESTROY) {
        RemoveWindowSubclass(hwnd, TreeSubclassProc, uIdSubclass);
    }
    return DefSubclassProc(hwnd, uMsg, wParam, lParam);
}

AVIS_TREE_API void* AVIS_CALL AvisTree_CreateW(void* hParent, int ctrlId, int x, int y, int w, int h, int darkTheme) {
    EnsureTreeInit();
    HWND hwnd = CreateWindowExW(
        0,
        WC_TREEVIEWW,
        L"",
        WS_CHILD | WS_VISIBLE | WS_CLIPSIBLINGS | WS_TABSTOP |
        TVS_HASBUTTONS | TVS_HASLINES | TVS_LINESATROOT | TVS_SHOWSELALWAYS,
        x, y,
        (w > 0) ? w : 240,
        (h > 0) ? h : 540,
        (HWND)hParent,
        (HMENU)(INT_PTR)ctrlId,
        GetModuleHandleW(NULL),
        NULL
    );
    if (!hwnd) return NULL;

    if (g_hTreeFont) SendMessageW(hwnd, WM_SETFONT, (WPARAM)g_hTreeFont, TRUE);

    if (darkTheme) {
        TreeView_SetBkColor(hwnd, RGB(24, 28, 34));
        TreeView_SetTextColor(hwnd, RGB(230, 236, 244));
        TreeView_SetLineColor(hwnd, RGB(70, 82, 98));
    } else {
        TreeView_SetBkColor(hwnd, RGB(250, 251, 252));
        TreeView_SetTextColor(hwnd, RGB(25, 30, 38));
        TreeView_SetLineColor(hwnd, RGB(180, 190, 200));
    }

    SetWindowSubclass(hwnd, TreeSubclassProc, 1, 0);
    return (void*)hwnd;
}

AVIS_TREE_API void* AVIS_CALL AvisTree_CreateA(void* hParent, int ctrlId, int x, int y, int w, int h, int darkTheme) {
    return AvisTree_CreateW(hParent, ctrlId, x, y, w, h, darkTheme);
}

AVIS_TREE_API int AVIS_CALL AvisTree_Destroy(void* hTree) {
    if (!hTree || !IsWindow((HWND)hTree)) return 0;
    AvisTree_Clear(hTree);
    return DestroyWindow((HWND)hTree) ? 1 : 0;
}

AVIS_TREE_API int AVIS_CALL AvisTree_Resize(void* hTree, int x, int y, int w, int h) {
    if (!hTree || !IsWindow((HWND)hTree)) return 0;
    return MoveWindow((HWND)hTree, x, y, w, h, TRUE) ? 1 : 0;
}

AVIS_TREE_API void AVIS_CALL AvisTree_Clear(void* hTree) {
    if (!hTree || !IsWindow((HWND)hTree)) return;
    HWND hwnd = (HWND)hTree;
    HTREEITEM hRoot = TreeView_GetRoot(hwnd);
    while (hRoot) {
        HTREEITEM hNext = TreeView_GetNextSibling(hwnd, hRoot);
        TreeNodes_FreeSubtree(hwnd, hRoot);
        hRoot = hNext;
    }
    TreeView_DeleteAllItems(hwnd);
}

AVIS_TREE_API void AVIS_CALL AvisTree_Expand(void* hTree, void* hItem, int expand) {
    if (!hTree || !IsWindow((HWND)hTree) || !hItem) return;
    TreeView_Expand((HWND)hTree, (HTREEITEM)hItem, expand ? TVE_EXPAND : TVE_COLLAPSE);
}

AVIS_TREE_API void* AVIS_CALL AvisTree_GetSelectedItem(void* hTree) {
    if (!hTree || !IsWindow((HWND)hTree)) return NULL;
    return (void*)TreeView_GetSelection((HWND)hTree);
}

AVIS_TREE_API int AVIS_CALL AvisTree_SelectItem(void* hTree, void* hItem) {
    if (!hTree || !IsWindow((HWND)hTree)) return 0;
    return TreeView_SelectItem((HWND)hTree, (HTREEITEM)hItem) ? 1 : 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_hTreeFont) {
            DeleteObject(g_hTreeFont);
            g_hTreeFont = NULL;
        }
    }
    return TRUE;
}
