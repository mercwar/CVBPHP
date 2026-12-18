#pragma once
#include <windows.h>
#include <stdint.h>

#ifdef AVIS_CONSOLE_EXPORTS
#define ACON_API __declspec(dllexport)
#else
#define ACON_API __declspec(dllimport)
#endif

// Posted to attached PHP HWND whenever cmd.exe stdout/stderr or CData arrives
#define WM_AVIS_CONSOLE_CDATA (WM_APP + 0x55)

#ifdef __cplusplus
extern "C" {
#endif

ACON_API int      AvisCon_StartSession(const char* workDir);
ACON_API int      AvisCon_AttachToWindow(HWND hwndPhpWindow, int cdataPort);
ACON_API int      AvisCon_IsRunning(void);
ACON_API uint32_t AvisCon_GetPid(void);
ACON_API int      AvisCon_WriteCmdA(const char* cmdLine);
ACON_API int      AvisCon_WriteCDataA(const char* cdataBlock);
ACON_API int      AvisCon_ReadOutputA(char* outBuf, int maxBytes);
ACON_API int      AvisCon_ReadCDataA(const char* tag, char* outCDataBuf, int maxBytes);
ACON_API int      AvisCon_PostCDataA(const char* tag, const char* payload);
ACON_API int      AvisCon_AvailableBytes(void);
ACON_API void     AvisCon_ClearBuffer(void);
ACON_API void     AvisCon_Shutdown(void);

#ifdef __cplusplus
}
#endif
