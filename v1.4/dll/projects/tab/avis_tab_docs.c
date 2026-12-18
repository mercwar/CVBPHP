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

void TabCtrl_SyncActiveEditor(HWND hTab);

static wchar_t* Tab_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

static void Tab_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

TAB_DOC_META* TabDocs_GetMeta(HWND hTab, int index) {
    if (!hTab || !IsWindow(hTab) || index < 0 || index >= TabCtrl_GetItemCount(hTab)) return NULL;
    TCITEMW item;
    ZeroMemory(&item, sizeof(item));
    item.mask = TCIF_PARAM;
    if (!TabCtrl_GetItem(hTab, index, &item)) return NULL;
    return (TAB_DOC_META*)item.lParam;
}

void TabDocs_FreeAll(HWND hTab) {
    if (!hTab || !IsWindow(hTab)) return;
    int count = TabCtrl_GetItemCount(hTab);
    for (int i = 0; i < count; i++) {
        TAB_DOC_META* meta = TabDocs_GetMeta(hTab, i);
        if (meta) Tab_Free(meta);
    }
}

static void RefreshTabCaption(HWND hTab, int tabIndex, TAB_DOC_META* meta) {
    if (!hTab || !meta) return;
    wchar_t caption[140] = {0};
    lstrcpynW(caption, meta->title[0] ? meta->title : L"Untitled", 128);
    if (meta->isDirty) lstrcatW(caption, L" *");

    TCITEMW item;
    ZeroMemory(&item, sizeof(item));
    item.mask    = TCIF_TEXT;
    item.pszText = caption;
    TabCtrl_SetItem(hTab, tabIndex, &item);
}

static const wchar_t* ExtractFileNameW(const wchar_t* path) {
    if (!path || !path[0]) return L"Untitled";
    const wchar_t* last = path;
    for (const wchar_t* p = path; *p; p++) {
        if (*p == L'\\' || *p == L'/') last = p + 1;
    }
    return last[0] ? last : L"Untitled";
}

AVIS_TAB_API int AVIS_CALL AvisTab_AddTabW(void* hTab, const wchar_t* wTitle, const wchar_t* wFilePath, void* hEditorWnd) {
    if (!hTab || !IsWindow((HWND)hTab)) return -1;
    HWND hwnd = (HWND)hTab;

    TAB_DOC_META* meta = (TAB_DOC_META*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, sizeof(TAB_DOC_META));
    if (!meta) return -1;

    meta->hEditorWnd = (HWND)hEditorWnd;
    meta->isDirty    = 0;
    if (wFilePath && wFilePath[0]) lstrcpynW(meta->filePath, wFilePath, 512);
    if (wTitle && wTitle[0]) {
        lstrcpynW(meta->title, wTitle, 128);
    } else {
        lstrcpynW(meta->title, ExtractFileNameW(wFilePath), 128);
    }

    int newIdx = TabCtrl_GetItemCount(hwnd);
    TCITEMW item;
    ZeroMemory(&item, sizeof(item));
    item.mask    = TCIF_TEXT | TCIF_PARAM;
    item.pszText = meta->title;
    item.lParam  = (LPARAM)meta;

    int inserted = TabCtrl_InsertItem(hwnd, newIdx, &item);
    if (inserted < 0) {
        Tab_Free(meta);
        return -1;
    }

    TabCtrl_SetCurSel(hwnd, inserted);
    TabCtrl_SyncActiveEditor(hwnd);
    return inserted;
}

AVIS_TAB_API int AVIS_CALL AvisTab_AddTabA(void* hTab, const char* utf8Title, const char* utf8FilePath, void* hEditorWnd) {
    wchar_t* wTitle = (utf8Title && utf8Title[0]) ? Tab_ToWide(utf8Title) : NULL;
    wchar_t* wPath  = (utf8FilePath && utf8FilePath[0]) ? Tab_ToWide(utf8FilePath) : NULL;
    int idx = AvisTab_AddTabW(hTab, wTitle, wPath, hEditorWnd);
    Tab_Free(wPath);
    Tab_Free(wTitle);
    return idx;
}

AVIS_TAB_API int AVIS_CALL AvisTab_RemoveTab(void* hTab, int tabIndex, int destroyChildEditor) {
    if (!hTab || !IsWindow((HWND)hTab)) return 0;
    HWND hwnd = (HWND)hTab;
    int count = TabCtrl_GetItemCount(hwnd);
    if (tabIndex < 0 || tabIndex >= count) return 0;

    int curSel = TabCtrl_GetCurSel(hwnd);
    TAB_DOC_META* meta = TabDocs_GetMeta(hwnd, tabIndex);
    if (meta) {
        if (destroyChildEditor && meta->hEditorWnd && IsWindow(meta->hEditorWnd)) {
            DestroyWindow(meta->hEditorWnd);
        }
        Tab_Free(meta);
    }

    TabCtrl_DeleteItem(hwnd, tabIndex);
    int rem = TabCtrl_GetItemCount(hwnd);
    if (rem > 0) {
        int nextSel = (curSel >= rem) ? (rem - 1) : curSel;
        if (nextSel < 0) nextSel = 0;
        TabCtrl_SetCurSel(hwnd, nextSel);
        TabCtrl_SyncActiveEditor(hwnd);
    }
    return 1;
}

AVIS_TAB_API void* AVIS_CALL AvisTab_GetChildHwnd(void* hTab, int tabIndex) {
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    return meta ? (void*)meta->hEditorWnd : NULL;
}

AVIS_TAB_API int AVIS_CALL AvisTab_SetTitleW(void* hTab, int tabIndex, const wchar_t* wTitle) {
    HWND hwnd = (HWND)hTab;
    TAB_DOC_META* meta = TabDocs_GetMeta(hwnd, tabIndex);
    if (!meta || !wTitle || !wTitle[0]) return 0;
    lstrcpynW(meta->title, wTitle, 128);
    RefreshTabCaption(hwnd, tabIndex, meta);
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_SetTitleA(void* hTab, int tabIndex, const char* utf8Title) {
    wchar_t* wTitle = Tab_ToWide(utf8Title);
    int ok = AvisTab_SetTitleW(hTab, tabIndex, wTitle);
    Tab_Free(wTitle);
    return ok;
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetTitleW(void* hTab, int tabIndex, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    if (!meta) return 0;
    lstrcpynW(outBuf, meta->title, maxChars);
    return lstrlenW(outBuf);
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetTitleA(void* hTab, int tabIndex, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    if (!meta) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, meta->title, -1, outUtf8Buf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

AVIS_TAB_API int AVIS_CALL AvisTab_SetFilePathW(void* hTab, int tabIndex, const wchar_t* wFilePath) {
    HWND hwnd = (HWND)hTab;
    TAB_DOC_META* meta = TabDocs_GetMeta(hwnd, tabIndex);
    if (!meta) return 0;
    meta->filePath[0] = L'\0';
    if (wFilePath && wFilePath[0]) {
        lstrcpynW(meta->filePath, wFilePath, 512);
        lstrcpynW(meta->title, ExtractFileNameW(wFilePath), 128);
        RefreshTabCaption(hwnd, tabIndex, meta);
    }
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_SetFilePathA(void* hTab, int tabIndex, const char* utf8FilePath) {
    wchar_t* wPath = Tab_ToWide(utf8FilePath);
    int ok = AvisTab_SetFilePathW(hTab, tabIndex, wPath);
    Tab_Free(wPath);
    return ok;
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetFilePathW(void* hTab, int tabIndex, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    if (!meta) return 0;
    lstrcpynW(outBuf, meta->filePath, maxChars);
    return lstrlenW(outBuf);
}

AVIS_TAB_API int AVIS_CALL AvisTab_GetFilePathA(void* hTab, int tabIndex, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    if (!meta) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, meta->filePath, -1, outUtf8Buf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

AVIS_TAB_API int AVIS_CALL AvisTab_FindByPathW(void* hTab, const wchar_t* wFilePath) {
    if (!hTab || !IsWindow((HWND)hTab) || !wFilePath || !wFilePath[0]) return -1;
    HWND hwnd = (HWND)hTab;
    int count = TabCtrl_GetItemCount(hwnd);
    for (int i = 0; i < count; i++) {
        TAB_DOC_META* meta = TabDocs_GetMeta(hwnd, i);
        if (meta && meta->filePath[0] && lstrcmpiW(meta->filePath, wFilePath) == 0) {
            return i;
        }
    }
    return -1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_FindByPathA(void* hTab, const char* utf8FilePath) {
    wchar_t* wPath = Tab_ToWide(utf8FilePath);
    int idx = AvisTab_FindByPathW(hTab, wPath);
    Tab_Free(wPath);
    return idx;
}

AVIS_TAB_API int AVIS_CALL AvisTab_SetDirty(void* hTab, int tabIndex, int isDirty) {
    HWND hwnd = (HWND)hTab;
    TAB_DOC_META* meta = TabDocs_GetMeta(hwnd, tabIndex);
    if (!meta) return 0;
    int flag = isDirty ? 1 : 0;
    if (meta->isDirty != flag) {
        meta->isDirty = flag;
        RefreshTabCaption(hwnd, tabIndex, meta);
    }
    return 1;
}

AVIS_TAB_API int AVIS_CALL AvisTab_IsDirty(void* hTab, int tabIndex) {
    TAB_DOC_META* meta = TabDocs_GetMeta((HWND)hTab, tabIndex);
    return meta ? meta->isDirty : 0;
}
