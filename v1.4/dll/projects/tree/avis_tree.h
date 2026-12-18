#ifndef AVIS_TREE_H
#define AVIS_TREE_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_TREE_EXPORTS)
  #define AVIS_TREE_API __declspec(dllexport)
#else
  #define AVIS_TREE_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

/* Context menu command IDs sent via WM_COMMAND to parent window */
#define AVIS_TREE_CMD_OPEN       3101
#define AVIS_TREE_CMD_NEW_FILE   3102
#define AVIS_TREE_CMD_NEW_FOLDER 3103
#define AVIS_TREE_CMD_RENAME     3104
#define AVIS_TREE_CMD_DELETE     3105
#define AVIS_TREE_CMD_COPY_PATH  3106
#define AVIS_TREE_CMD_REFRESH    3107

#ifdef __cplusplus
extern "C" {
#endif

// 1. TreeView Control Lifecycle, Theme, Layout & Selection (avis_tree_ctrl.c)
AVIS_TREE_API void* AVIS_CALL AvisTree_CreateW(void* hParent, int ctrlId, int x, int y, int w, int h, int darkTheme);
AVIS_TREE_API void* AVIS_CALL AvisTree_CreateA(void* hParent, int ctrlId, int x, int y, int w, int h, int darkTheme);
AVIS_TREE_API int   AVIS_CALL AvisTree_Destroy(void* hTree);
AVIS_TREE_API int   AVIS_CALL AvisTree_Resize(void* hTree, int x, int y, int w, int h);
AVIS_TREE_API void  AVIS_CALL AvisTree_Clear(void* hTree);
AVIS_TREE_API void  AVIS_CALL AvisTree_Expand(void* hTree, void* hItem, int expand);
AVIS_TREE_API void* AVIS_CALL AvisTree_GetSelectedItem(void* hTree);
AVIS_TREE_API int   AVIS_CALL AvisTree_SelectItem(void* hTree, void* hItem);

// 2. Tree Nodes, Metadata Tags & Spec Loader (avis_tree_nodes.c)
AVIS_TREE_API void* AVIS_CALL AvisTree_AddNodeW(void* hTree, void* hParentItem, const wchar_t* wLabel, const wchar_t* wTagPath, int isFolder);
AVIS_TREE_API void* AVIS_CALL AvisTree_AddNodeA(void* hTree, void* hParentItem, const char* utf8Label, const char* utf8TagPath, int isFolder);
AVIS_TREE_API int   AVIS_CALL AvisTree_RemoveNode(void* hTree, void* hItem);

AVIS_TREE_API int   AVIS_CALL AvisTree_IsItemFolder(void* hTree, void* hItem);
AVIS_TREE_API int   AVIS_CALL AvisTree_SetItemTextW(void* hTree, void* hItem, const wchar_t* wLabel);
AVIS_TREE_API int   AVIS_CALL AvisTree_SetItemTextA(void* hTree, void* hItem, const char* utf8Label);
AVIS_TREE_API int   AVIS_CALL AvisTree_GetItemTextW(void* hTree, void* hItem, wchar_t* outTextBuf, int maxChars);
AVIS_TREE_API int   AVIS_CALL AvisTree_GetItemTextA(void* hTree, void* hItem, char* outUtf8Buf, int maxBytes);
AVIS_TREE_API int   AVIS_CALL AvisTree_GetItemTagW(void* hTree, void* hItem, wchar_t* outTagBuf, int maxChars);
AVIS_TREE_API int   AVIS_CALL AvisTree_GetItemTagA(void* hTree, void* hItem, char* outUtf8Buf, int maxBytes);
AVIS_TREE_API void* AVIS_CALL AvisTree_FindByTagW(void* hTree, const wchar_t* wTagPath);
AVIS_TREE_API void* AVIS_CALL AvisTree_FindByTagA(void* hTree, const char* utf8TagPath);

// Bulk Pipe-Delimited Tree Builder: "parentTag|label|tagPath|isFolder\n..."
AVIS_TREE_API int   AVIS_CALL AvisTree_LoadSpecW(void* hTree, const wchar_t* wPipeSpec);
AVIS_TREE_API int   AVIS_CALL AvisTree_LoadSpecA(void* hTree, const char* utf8PipeSpec);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_TREE_H */
