#ifndef AVIS_MSVCEX_H
#define AVIS_MSVCEX_H

#include <windows.h>

#ifdef AVIS_MSVCEX_EXPORTS
#define AVIS_MSVCEX_API __declspec(dllexport)
#else
#define AVIS_MSVCEX_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

typedef enum {
    AVIS_DBG_EVT_NONE          = 0,
    AVIS_DBG_EVT_PROCESS_START = 1,
    AVIS_DBG_EVT_PROCESS_EXIT  = 2,
    AVIS_DBG_EVT_BREAKPOINT    = 3,
    AVIS_DBG_EVT_SINGLE_STEP   = 4,
    AVIS_DBG_EVT_EXCEPTION     = 5,
    AVIS_DBG_EVT_DLL_LOAD      = 6,
    AVIS_DBG_EVT_DLL_UNLOAD    = 7,
    AVIS_DBG_EVT_OUTPUT_STRING = 8
} AVIS_DBG_EVENT_KIND;

typedef void* AVIS_DBG_SESSION;

/* 1. Session Setup (CVBPHP Supplies Target & Symbol Roots — Zero Hardcoded Paths) */
AVIS_MSVCEX_API AVIS_DBG_SESSION AvisDbg_CreateSession(
    const char* targetExePath,
    const char* cmdLineArgs,
    const char* workDir,
    const char* symbolSearchPaths
);
AVIS_MSVCEX_API void  AvisDbg_AddSymbolPath(AVIS_DBG_SESSION session, const char* dirPath);
AVIS_MSVCEX_API int   AvisDbg_Launch(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API int   AvisDbg_Attach(AVIS_DBG_SESSION session, DWORD pid);
AVIS_MSVCEX_API void  AvisDbg_Terminate(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API void  AvisDbg_FreeSession(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API DWORD AvisDbg_GetProcessId(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API int   AvisDbg_IsRunning(AVIS_DBG_SESSION session);

/* 2. Breakpoints (By Source File + Line via PDB, or Raw Address) */
AVIS_MSVCEX_API int     AvisDbg_AddBreakpointByLine(AVIS_DBG_SESSION session, const char* sourceFile, int lineNumber);
AVIS_MSVCEX_API int     AvisDbg_AddBreakpointByAddr(AVIS_DBG_SESSION session, DWORD64 address);
AVIS_MSVCEX_API int     AvisDbg_RemoveBreakpoint(AVIS_DBG_SESSION session, int bpId);
AVIS_MSVCEX_API void    AvisDbg_ClearAllBreakpoints(AVIS_DBG_SESSION session);

/* 3. Execution Control & Event Pumping */
AVIS_MSVCEX_API int     AvisDbg_WaitForEvent(AVIS_DBG_SESSION session, DWORD timeoutMs);
AVIS_MSVCEX_API int     AvisDbg_Continue(AVIS_DBG_SESSION session, int handleException);
AVIS_MSVCEX_API int     AvisDbg_StepInto(AVIS_DBG_SESSION session);

/* 4. Current Stopped Event Inspection */
AVIS_MSVCEX_API AVIS_DBG_EVENT_KIND AvisDbg_GetEventKind(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API DWORD               AvisDbg_GetEventThreadId(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API DWORD               AvisDbg_GetExceptionCode(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API DWORD64             AvisDbg_GetExceptionAddress(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API const char*         AvisDbg_GetEventText(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API const char*         AvisDbg_GetCurrentSourceFile(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API int                 AvisDbg_GetCurrentSourceLine(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API const char*         AvisDbg_GetCurrentSymbolName(AVIS_DBG_SESSION session);

/* 5. Call Stack & x64 Register Inspection */
AVIS_MSVCEX_API int         AvisDbg_CaptureCallStack(AVIS_DBG_SESSION session, int maxFrames);
AVIS_MSVCEX_API int         AvisDbg_GetFrameCount(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API DWORD64     AvisDbg_GetFrameAddress(AVIS_DBG_SESSION session, int frameIndex);
AVIS_MSVCEX_API const char* AvisDbg_GetFrameSymbol(AVIS_DBG_SESSION session, int frameIndex);
AVIS_MSVCEX_API const char* AvisDbg_GetFrameFile(AVIS_DBG_SESSION session, int frameIndex);
AVIS_MSVCEX_API int         AvisDbg_GetFrameLine(AVIS_DBG_SESSION session, int frameIndex);
AVIS_MSVCEX_API DWORD64     AvisDbg_GetRegister(AVIS_DBG_SESSION session, const char* regName);
AVIS_MSVCEX_API size_t      AvisDbg_ReadMemory(AVIS_DBG_SESSION session, DWORD64 address, void* outBuf, size_t size);

/* 6. Rolling Diagnostic & OutputDebugString Log Buffer */
AVIS_MSVCEX_API int         AvisDbg_GetLogCount(AVIS_DBG_SESSION session);
AVIS_MSVCEX_API const char* AvisDbg_GetLogLine(AVIS_DBG_SESSION session, int index);
AVIS_MSVCEX_API void        AvisDbg_ClearLog(AVIS_DBG_SESSION session);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_MSVCEX_H */
