#ifndef AVIS_TREE_EXPORTS
#define AVIS_TREE_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <commctrl.h>
#include "avis_tree.h"

typedef struct _TREE_NODE_META {
    int     isFolder;
    wchar_t label[160];
    wchar_t tagPath[512];
} TREE_NODE_META;

static wchar_t* Tree_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

static void Tree_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

static TREE_NODE_META* GetNodeMeta(HWND hTree, HTREEITEM hItem) {
    if (!hTree || !IsWindow(hTree) || !hItem) return NULL;
    TVITEMW tvi;
    ZeroMemory(&tvi, sizeof(tvi));
    tvi.mask  = TVIF_PARAM;
    tvi.hItem = hItem;
    if (!TreeView_GetItem(hTree, &tvi)) return NULL;
    return (TREE_NODE_META*)tvi.lParam;
}

void TreeNodes_FreeSubtree(HWND hTree, HTREEITEM hItem) {
    if (!hTree || !hItem) return;
    HTREEITEM hChild = TreeView_GetChild(hTree, hItem);
    while (hChild) {
        HTREEITEM hNext = TreeView_GetNextSibling(hTree, hChild);
        TreeNodes_FreeSubtree(hTree, hChild);
        hChild = hNext;
    }
    TREE_NODE_META* meta = GetNodeMeta(hTree, hItem);
    if (meta) Tree_Free(meta);
}

AVIS_TREE_API void* AVIS_CALL AvisTree_AddNodeW(void* hTree, void* hParentItem, const wchar_t* wLabel, const wchar_t* wTagPath, int isFolder) {
    if (!hTree || !IsWindow((HWND)hTree)) return NULL;
    HWND hwnd = (HWND)hTree;

    TREE_NODE_META* meta = (TREE_NODE_META*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, sizeof(TREE_NODE_META));
    if (!meta) return NULL;

    meta->isFolder = isFolder ? 1 : 0;
    lstrcpynW(meta->label, (wLabel && wLabel[0]) ? wLabel : L"Item", 160);
    if (wTagPath && wTagPath[0]) lstrcpynW(meta->tagPath, wTagPath, 512);

    TVINSERTSTRUCTW tvis;
    ZeroMemory(&tvis, sizeof(tvis));
    tvis.hParent      = hParentItem ? (HTREEITEM)hParentItem : TVI_ROOT;
    tvis.hInsertAfter = TVI_LAST;
    tvis.item.mask    = TVIF_TEXT | TVIF_PARAM;
    tvis.item.pszText = meta->label;
    tvis.item.lParam  = (LPARAM)meta;

    HTREEITEM hNew = TreeView_InsertItem(hwnd, &tvis);
    if (!hNew) {
        Tree_Free(meta);
        return NULL;
    }
    return (void*)hNew;
}

AVIS_TREE_API void* AVIS_CALL AvisTree_AddNodeA(void* hTree, void* hParentItem, const char* utf8Label, const char* utf8TagPath, int isFolder) {
    wchar_t* wLbl = Tree_ToWide(utf8Label ? utf8Label : "Item");
    wchar_t* wTag = (utf8TagPath && utf8TagPath[0]) ? Tree_ToWide(utf8TagPath) : NULL;
    void* res = AvisTree_AddNodeW(hTree, hParentItem, wLbl, wTag, isFolder);
    Tree_Free(wTag);
    Tree_Free(wLbl);
    return res;
}

AVIS_TREE_API int AVIS_CALL AvisTree_RemoveNode(void* hTree, void* hItem) {
    if (!hTree || !IsWindow((HWND)hTree) || !hItem) return 0;
    HWND hwnd = (HWND)hTree;
    TreeNodes_FreeSubtree(hwnd, (HTREEITEM)hItem);
    return TreeView_DeleteItem(hwnd, (HTREEITEM)hItem) ? 1 : 0;
}

AVIS_TREE_API int AVIS_CALL AvisTree_IsItemFolder(void* hTree, void* hItem) {
    TREE_NODE_META* meta = GetNodeMeta((HWND)hTree, (HTREEITEM)hItem);
    return meta ? meta->isFolder : 0;
}

AVIS_TREE_API int AVIS_CALL AvisTree_SetItemTextW(void* hTree, void* hItem, const wchar_t* wLabel) {
    HWND hwnd = (HWND)hTree;
    TREE_NODE_META* meta = GetNodeMeta(hwnd, (HTREEITEM)hItem);
    if (!meta || !wLabel || !wLabel[0]) return 0;
    lstrcpynW(meta->label, wLabel, 160);

    TVITEMW tvi;
    ZeroMemory(&tvi, sizeof(tvi));
    tvi.mask    = TVIF_TEXT;
    tvi.hItem   = (HTREEITEM)hItem;
    tvi.pszText = meta->label;
    return TreeView_SetItem(hwnd, &tvi) ? 1 : 0;
}

AVIS_TREE_API int AVIS_CALL AvisTree_SetItemTextA(void* hTree, void* hItem, const char* utf8Label) {
    wchar_t* wLbl = Tree_ToWide(utf8Label);
    int ok = AvisTree_SetItemTextW(hTree, hItem, wLbl);
    Tree_Free(wLbl);
    return ok;
}

AVIS_TREE_API int AVIS_CALL AvisTree_GetItemTextW(void* hTree, void* hItem, wchar_t* outTextBuf, int maxChars) {
    if (!outTextBuf || maxChars <= 0) return 0;
    outTextBuf[0] = L'\0';
    TREE_NODE_META* meta = GetNodeMeta((HWND)hTree, (HTREEITEM)hItem);
    if (!meta) return 0;
    lstrcpynW(outTextBuf, meta->label, maxChars);
    return lstrlenW(outTextBuf);
}

AVIS_TREE_API int AVIS_CALL AvisTree_GetItemTextA(void* hTree, void* hItem, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    TREE_NODE_META* meta = GetNodeMeta((HWND)hTree, (HTREEITEM)hItem);
    if (!meta) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, meta->label, -1, outUtf8Buf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

AVIS_TREE_API int AVIS_CALL AvisTree_GetItemTagW(void* hTree, void* hItem, wchar_t* outTagBuf, int maxChars) {
    if (!outTagBuf || maxChars <= 0) return 0;
    outTagBuf[0] = L'\0';
    TREE_NODE_META* meta = GetNodeMeta((HWND)hTree, (HTREEITEM)hItem);
    if (!meta) return 0;
    lstrcpynW(outTagBuf, meta->tagPath, maxChars);
    return lstrlenW(outTagBuf);
}

AVIS_TREE_API int AVIS_CALL AvisTree_GetItemTagA(void* hTree, void* hItem, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    TREE_NODE_META* meta = GetNodeMeta((HWND)hTree, (HTREEITEM)hItem);
    if (!meta) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, meta->tagPath, -1, outUtf8Buf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

static HTREEITEM FindSubtreeByTagW(HWND hTree, HTREEITEM hNode, const wchar_t* wTagPath) {
    while (hNode) {
        TREE_NODE_META* meta = GetNodeMeta(hTree, hNode);
        if (meta && meta->tagPath[0] && lstrcmpiW(meta->tagPath, wTagPath) == 0) {
            return hNode;
        }
        HTREEITEM hChild = TreeView_GetChild(hTree, hNode);
        if (hChild) {
            HTREEITEM found = FindSubtreeByTagW(hTree, hChild, wTagPath);
            if (found) return found;
        }
        hNode = TreeView_GetNextSibling(hTree, hNode);
    }
    return NULL;
}

AVIS_TREE_API void* AVIS_CALL AvisTree_FindByTagW(void* hTree, const wchar_t* wTagPath) {
    if (!hTree || !IsWindow((HWND)hTree) || !wTagPath || !wTagPath[0]) return NULL;
    HWND hwnd = (HWND)hTree;
    return (void*)FindSubtreeByTagW(hwnd, TreeView_GetRoot(hwnd), wTagPath);
}

AVIS_TREE_API void* AVIS_CALL AvisTree_FindByTagA(void* hTree, const char* utf8TagPath) {
    wchar_t* wTag = Tree_ToWide(utf8TagPath);
    void* res = AvisTree_FindByTagW(hTree, wTag);
    Tree_Free(wTag);
    return res;
}

/* Format per line: "parentTag|label|tagPath|isFolder" */
AVIS_TREE_API int AVIS_CALL AvisTree_LoadSpecW(void* hTree, const wchar_t* wPipeSpec) {
    if (!hTree || !IsWindow((HWND)hTree) || !wPipeSpec || !wPipeSpec[0]) return 0;
    int added = 0;
    const wchar_t* p = wPipeSpec;

    while (*p) {
        while (*p == L'\r' || *p == L'\n') p++;
        if (!*p) break;

        const wchar_t* lineEnd = p;
        while (*lineEnd && *lineEnd != L'\r' && *lineEnd != L'\n') lineEnd++;

        const wchar_t* fields[4] = { p, NULL, NULL, NULL };
        int fieldLens[4] = { 0, 0, 0, 0 };
        int fIdx = 0;
        const wchar_t* seg = p;

        for (const wchar_t* scan = p; scan <= lineEnd; scan++) {
            if (scan == lineEnd || *scan == L'|') {
                if (fIdx < 4) {
                    fields[fIdx]    = seg;
                    fieldLens[fIdx] = (int)(scan - seg);
                    fIdx++;
                }
                seg = scan + 1;
            }
        }

        if (fIdx >= 2) {
            wchar_t parentTag[512] = {0};
            wchar_t label[160]     = {0};
            wchar_t tagPath[512]   = {0};

            int pLen = (fieldLens[0] < 511) ? fieldLens[0] : 511;
            if (pLen > 0) CopyMemory(parentTag, fields[0], (size_t)pLen * sizeof(wchar_t));

            int lLen = (fieldLens[1] < 159) ? fieldLens[1] : 159;
            if (lLen > 0) CopyMemory(label, fields[1], (size_t)lLen * sizeof(wchar_t));

            if (fIdx >= 3) {
                int tLen = (fieldLens[2] < 511) ? fieldLens[2] : 511;
                if (tLen > 0) CopyMemory(tagPath, fields[2], (size_t)tLen * sizeof(wchar_t));
            }

            int isFolder = (fIdx >= 4 && fieldLens[3] > 0 && fields[3][0] == L'1') ? 1 : 0;
            void* hParent = parentTag[0] ? AvisTree_FindByTagW(hTree, parentTag) : NULL;

            if (AvisTree_AddNodeW(hTree, hParent, label[0] ? label : L"Item", tagPath, isFolder)) {
                added++;
            }
        }

        p = lineEnd;
    }
    return added;
}

AVIS_TREE_API int AVIS_CALL AvisTree_LoadSpecA(void* hTree, const char* utf8PipeSpec) {
    wchar_t* wSpec = Tree_ToWide(utf8PipeSpec);
    int res = AvisTree_LoadSpecW(hTree, wSpec);
    Tree_Free(wSpec);
    return res;
}
