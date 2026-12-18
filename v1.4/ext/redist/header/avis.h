#ifndef AVIS_H
#define AVIS_H

#ifndef WIN32_LEAN_AND_MEAN
#define WIN32_LEAN_AND_MEAN
#endif
#include <windows.h>
#include <stdint.h>

#ifdef AVIS_EXPORTS
#define AVIS_API __declspec(dllexport)
#else
#define AVIS_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

/* Double-click / rundll32 entry points */
AVIS_API void CALLBACK Avis_EntryW(HWND hwnd, HINSTANCE hinst, LPWSTR lpszCmdLine, int nCmdShow);
AVIS_API void CALLBACK Avis_Entry(HWND hwnd, HINSTANCE hinst, LPSTR lpszCmdLine, int nCmdShow);
AVIS_API const char*   Avis_GetHostVersion(void);

/* Service gateway backed by statically linked avis_dll */
AVIS_API HMODULE       Avis_LoadModuleW(const wchar_t* moduleNameOrPath);
AVIS_API FARPROC       Avis_GetModuleProc(HMODULE hMod, const char* procName);
AVIS_API int           Avis_UnloadModule(HMODULE hMod);
AVIS_API const wchar_t* Avis_GetExtDir(void);
AVIS_API const wchar_t* Avis_GetRedistDllDir(void);
AVIS_API void          Avis_WriteBootLogW(const wchar_t* text);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_H */
