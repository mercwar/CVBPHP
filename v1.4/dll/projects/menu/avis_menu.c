#define AVIS_MENU_EXPORTS
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include "avis_menu.h"

static wchar_t* Menu_Utf8ToWide(const char* utf8)
{
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (!w) return NULL;
    MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

static void Menu_Free(void* p)
{
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)hinstDLL;
    (void)fdwReason;
    (void)lpvReserved;
    return TRUE;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_Init(void)
{
    return 1;
}

AVIS_MENU_API uint64_t AVIS_CALL AvisMenu_CreateBar(void)
{
    return (uint64_t)(uintptr_t)CreateMenu();
}

AVIS_MENU_API uint64_t AVIS_CALL AvisMenu_CreatePopup(void)
{
    return (uint64_t)(uintptr_t)CreatePopupMenu();
}

AVIS_MENU_API int AVIS_CALL AvisMenu_Destroy(uint64_t hMenu)
{
    if (!hMenu) return 0;
    return DestroyMenu((HMENU)(uintptr_t)hMenu) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AppendItemW(uint64_t hMenu, uint32_t itemId, const wchar_t* wLabel, uint32_t flags)
{
    if (!hMenu || !wLabel) return 0;
    UINT uFlags = MF_STRING | (UINT)flags;
    return AppendMenuW((HMENU)(uintptr_t)hMenu, uFlags, (UINT_PTR)itemId, wLabel) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AppendItemA(uint64_t hMenu, uint32_t itemId, const char* utf8Label, uint32_t flags)
{
    wchar_t* w = Menu_Utf8ToWide(utf8Label);
    if (!w) return 0;
    int rc = AvisMenu_AppendItemW(hMenu, itemId, w, flags);
    Menu_Free(w);
    return rc;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AppendSubMenuW(uint64_t hMenu, uint64_t hSubMenu, const wchar_t* wLabel)
{
    if (!hMenu || !hSubMenu || !wLabel) return 0;
    return AppendMenuW((HMENU)(uintptr_t)hMenu, MF_POPUP | MF_STRING, (UINT_PTR)(HMENU)(uintptr_t)hSubMenu, wLabel) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AppendSubMenuA(uint64_t hMenu, uint64_t hSubMenu, const char* utf8Label)
{
    wchar_t* w = Menu_Utf8ToWide(utf8Label);
    if (!w) return 0;
    int rc = AvisMenu_AppendSubMenuW(hMenu, hSubMenu, w);
    Menu_Free(w);
    return rc;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AppendSeparator(uint64_t hMenu)
{
    if (!hMenu) return 0;
    return AppendMenuW((HMENU)(uintptr_t)hMenu, MF_SEPARATOR, 0, NULL) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_AttachToWindow(void* hWnd, uint64_t hMenuBar)
{
    if (!hWnd || !hMenuBar) return 0;
    BOOL ok = SetMenu((HWND)hWnd, (HMENU)(uintptr_t)hMenuBar);
    if (ok) DrawMenuBar((HWND)hWnd);
    return ok ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_RedrawBar(void* hWnd)
{
    if (!hWnd) return 0;
    return DrawMenuBar((HWND)hWnd) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_SetItemEnabled(uint64_t hMenu, uint32_t itemId, int enabled)
{
    if (!hMenu) return 0;
    UINT flag = MF_BYCOMMAND | (enabled ? MF_ENABLED : (MF_DISABLED | MF_GRAYED));
    return (EnableMenuItem((HMENU)(uintptr_t)hMenu, (UINT)itemId, flag) != (DWORD)-1) ? 1 : 0;
}

AVIS_MENU_API int AVIS_CALL AvisMenu_SetItemChecked(uint64_t hMenu, uint32_t itemId, int checked)
{
    if (!hMenu) return 0;
    UINT flag = MF_BYCOMMAND | (checked ? MF_CHECKED : MF_UNCHECKED);
    return (CheckMenuItem((HMENU)(uintptr_t)hMenu, (UINT)itemId, flag) != (DWORD)-1) ? 1 : 0;
}

AVIS_MENU_API uint32_t AVIS_CALL AvisMenu_ShowContextMenu(uint64_t hPopupMenu, void* hWnd, int screenX, int screenY)
{
    if (!hPopupMenu || !hWnd) return 0;
    SetForegroundWindow((HWND)hWnd);
    BOOL cmd = TrackPopupMenu(
        (HMENU)(uintptr_t)hPopupMenu,
        TPM_RETURNCMD | TPM_NONOTIFY | TPM_RIGHTBUTTON,
        screenX,
        screenY,
        0,
        (HWND)hWnd,
        NULL
    );
    return (uint32_t)cmd;
}
