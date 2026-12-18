#ifndef AVIS_TAB_H
#define AVIS_TAB_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_TAB_EXPORTS)
  #define AVIS_TAB_API __declspec(dllexport)
#else
  #define AVIS_TAB_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. Tab Control Lifecycle, Layout & Selection (avis_tab_ctrl.c)
AVIS_TAB_API void* AVIS_CALL AvisTab_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height);
AVIS_TAB_API void* AVIS_CALL AvisTab_CreateA(void* parentHwnd, int controlId, int x, int y, int width, int height);
AVIS_TAB_API int   AVIS_CALL AvisTab_Destroy(void* hTab);
AVIS_TAB_API int   AVIS_CALL AvisTab_Resize(void* hTab, int x, int y, int width, int height);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetContentRect(void* hTab, int* outX, int* outY, int* outW, int* outH);

AVIS_TAB_API int   AVIS_CALL AvisTab_GetCount(void* hTab);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetSelected(void* hTab);
AVIS_TAB_API int   AVIS_CALL AvisTab_Select(void* hTab, int tabIndex);
AVIS_TAB_API int   AVIS_CALL AvisTab_HitTest(void* hTab, int clientX, int clientY);

// 2. File Tab Management & Scintilla Editor Binding (avis_tab_docs.c)
AVIS_TAB_API int   AVIS_CALL AvisTab_AddTabW(void* hTab, const wchar_t* wTitle, const wchar_t* wFilePath, void* hEditorWnd);
AVIS_TAB_API int   AVIS_CALL AvisTab_AddTabA(void* hTab, const char* utf8Title, const char* utf8FilePath, void* hEditorWnd);
AVIS_TAB_API int   AVIS_CALL AvisTab_RemoveTab(void* hTab, int tabIndex, int destroyChildEditor);

AVIS_TAB_API void* AVIS_CALL AvisTab_GetChildHwnd(void* hTab, int tabIndex);
AVIS_TAB_API int   AVIS_CALL AvisTab_SetTitleW(void* hTab, int tabIndex, const wchar_t* wTitle);
AVIS_TAB_API int   AVIS_CALL AvisTab_SetTitleA(void* hTab, int tabIndex, const char* utf8Title);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetTitleW(void* hTab, int tabIndex, wchar_t* outBuf, int maxChars);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetTitleA(void* hTab, int tabIndex, char* outUtf8Buf, int maxBytes);

AVIS_TAB_API int   AVIS_CALL AvisTab_SetFilePathW(void* hTab, int tabIndex, const wchar_t* wFilePath);
AVIS_TAB_API int   AVIS_CALL AvisTab_SetFilePathA(void* hTab, int tabIndex, const char* utf8FilePath);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetFilePathW(void* hTab, int tabIndex, wchar_t* outBuf, int maxChars);
AVIS_TAB_API int   AVIS_CALL AvisTab_GetFilePathA(void* hTab, int tabIndex, char* outUtf8Buf, int maxBytes);
AVIS_TAB_API int   AVIS_CALL AvisTab_FindByPathW(void* hTab, const wchar_t* wFilePath);
AVIS_TAB_API int   AVIS_CALL AvisTab_FindByPathA(void* hTab, const char* utf8FilePath);

AVIS_TAB_API int   AVIS_CALL AvisTab_SetDirty(void* hTab, int tabIndex, int isDirty);
AVIS_TAB_API int   AVIS_CALL AvisTab_IsDirty(void* hTab, int tabIndex);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_TAB_H */
