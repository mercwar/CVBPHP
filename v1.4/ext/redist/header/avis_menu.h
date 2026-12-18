#ifndef AVIS_MENU_H
#define AVIS_MENU_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_MENU_EXPORTS)
  #define AVIS_MENU_API __declspec(dllexport)
#else
  #define AVIS_MENU_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

AVIS_MENU_API int      AVIS_CALL AvisMenu_Init(void);
AVIS_MENU_API uint64_t AVIS_CALL AvisMenu_CreateBar(void);
AVIS_MENU_API uint64_t AVIS_CALL AvisMenu_CreatePopup(void);
AVIS_MENU_API int      AVIS_CALL AvisMenu_Destroy(uint64_t hMenu);

AVIS_MENU_API int      AVIS_CALL AvisMenu_AppendItemW(uint64_t hMenu, uint32_t itemId, const wchar_t* wLabel, uint32_t flags);
AVIS_MENU_API int      AVIS_CALL AvisMenu_AppendItemA(uint64_t hMenu, uint32_t itemId, const char* utf8Label, uint32_t flags);
AVIS_MENU_API int      AVIS_CALL AvisMenu_AppendSubMenuW(uint64_t hMenu, uint64_t hSubMenu, const wchar_t* wLabel);
AVIS_MENU_API int      AVIS_CALL AvisMenu_AppendSubMenuA(uint64_t hMenu, uint64_t hSubMenu, const char* utf8Label);
AVIS_MENU_API int      AVIS_CALL AvisMenu_AppendSeparator(uint64_t hMenu);

AVIS_MENU_API int      AVIS_CALL AvisMenu_AttachToWindow(void* hWnd, uint64_t hMenuBar);
AVIS_MENU_API int      AVIS_CALL AvisMenu_RedrawBar(void* hWnd);
AVIS_MENU_API int      AVIS_CALL AvisMenu_SetItemEnabled(uint64_t hMenu, uint32_t itemId, int enabled);
AVIS_MENU_API int      AVIS_CALL AvisMenu_SetItemChecked(uint64_t hMenu, uint32_t itemId, int checked);
AVIS_MENU_API uint32_t AVIS_CALL AvisMenu_ShowContextMenu(uint64_t hPopupMenu, void* hWnd, int screenX, int screenY);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_MENU_H */
