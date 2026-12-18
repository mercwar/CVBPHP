#ifndef AVIS_WINCTRL_H
#define AVIS_WINCTRL_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_WINCTRL_EXPORTS)
  #define AVIS_WINCTRL_API __declspec(dllexport)
#else
  #define AVIS_WINCTRL_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. MDI Frame, MDI Client, MDI Child & Window Lifecycle (avis_winctrl_mdi.c)
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_Init(void);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateWindowW(void* hParent, int ctrlId, const wchar_t* wTitle, int x, int y, int w, int h, uint32_t style, uint32_t exStyle);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateWindowA(void* hParent, int ctrlId, const char* utf8Title, int x, int y, int w, int h, uint32_t style, uint32_t exStyle);

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiFrameW(const wchar_t* wTitle, int x, int y, int w, int h, void* hMenu, int darkTheme);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiFrameA(const char* utf8Title, int x, int y, int w, int h, void* hMenu, int darkTheme);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiClient(void* hMdiFrame, void* hWindowSubMenu, int firstChildId, int x, int y, int w, int h);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiChildW(void* hMdiClient, const wchar_t* wTitle, int x, int y, int w, int h, int darkTheme);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateMdiChildA(void* hMdiClient, const char* utf8Title, int x, int y, int w, int h, int darkTheme);

AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_MdiCascade(void* hMdiClient);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_MdiTile(void* hMdiClient, int horizontal);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_MdiArrangeIcons(void* hMdiClient);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_MdiGetActive(void* hMdiClient);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_MdiActivate(void* hMdiClient, void* hMdiChild);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_MdiCloseChild(void* hMdiClient, void* hMdiChild);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_PumpMessages(void* hMdiClient, int maxMessages);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_PopLastCommand(void* hWnd, int* outCtrlId, int* outNotifyCode);

// 2. Win32 Common Controls & Unified Control Operations (avis_winctrl_ctrls.c)
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateControlW(void* hParent, const wchar_t* wType, int ctrlId, const wchar_t* wText, int x, int y, int w, int h, uint32_t extraStyle);
AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateControlA(void* hParent, const char* utf8Type, int ctrlId, const char* utf8Text, int x, int y, int w, int h, uint32_t extraStyle);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_Destroy(void* hWnd);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_SetBounds(void* hWnd, int x, int y, int w, int h);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_Show(void* hWnd, int showCmd);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_Enable(void* hWnd, int enable);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_SetFocus(void* hWnd);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_SetTextW(void* hWnd, const wchar_t* wText);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_SetTextA(void* hWnd, const char* utf8Text);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_GetTextW(void* hWnd, wchar_t* outBuf, int maxChars);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_GetTextA(void* hWnd, char* outUtf8Buf, int maxBytes);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_AddItemW(void* hCtrl, const wchar_t* wItem);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_AddItemA(void* hCtrl, const char* utf8Item);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_ClearItems(void* hCtrl);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_GetSelIndex(void* hCtrl);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_SetSelIndex(void* hCtrl, int index);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_GetChecked(void* hCtrl);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_SetChecked(void* hCtrl, int checked);
AVIS_WINCTRL_API void  AVIS_CALL AvisWinCtrl_SetProgress(void* hCtrl, int pos, int minVal, int maxVal);

AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_ListViewAddColW(void* hListView, int colIndex, const wchar_t* wTitle, int width);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_ListViewAddColA(void* hListView, int colIndex, const char* utf8Title, int width);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_ListViewAddRowW(void* hListView, const wchar_t* wPipeCells);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_ListViewAddRowA(void* hListView, const char* utf8PipeCells);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_StatusBarSetParts(void* hStatusBar, int count, const int* rightEdges);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_StatusBarSetTextW(void* hStatusBar, int partIndex, const wchar_t* wText);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_StatusBarSetTextA(void* hStatusBar, int partIndex, const char* utf8Text);

// 3. Declarative Data-Source Form & MDI Spec Builder (avis_winctrl_spec.c)
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_BuildFromSpecW(void* hDefaultParent, const wchar_t* wSpecData, wchar_t* outIdHwndMap, int maxChars);
AVIS_WINCTRL_API int   AVIS_CALL AvisWinCtrl_BuildFromSpecA(void* hDefaultParent, const char* utf8SpecData, char* outUtf8Map, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_WINCTRL_H */
