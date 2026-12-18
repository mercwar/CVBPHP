#ifndef AVIS_MSVCEX_INTERNAL_H
#define AVIS_MSVCEX_INTERNAL_H

#include "avis_msvcex.h"
#include <dbghelp.h>

#define AVIS_MAX_BREAKPOINTS 256
#define AVIS_MAX_FRAMES      64

typedef struct {
    int     id;
    int     active;
    int     enabled;
    DWORD64 address;
    BYTE    origByte;
    char    sourceFile[MAX_PATH];
    int     lineNumber;
} DBG_BP_ENTRY;

typedef struct {
    DWORD64 address;
    char    symbolName[256];
    char    fileName[MAX_PATH];
    int     lineNumber;
} DBG_STACK_FRAME;

typedef struct {
    char                targetExe[MAX_PATH];
    char                cmdArgs[2048];
    char                workDir[MAX_PATH];
    char                symbolPaths[4096];

    HANDLE              hProcess;
    HANDLE              hMainThread;
    DWORD               processId;
    DWORD               activeThreadId;
    int                 running;
    int                 symbolsReady;
    int                 initialBpSeen;

    DBG_BP_ENTRY        bps[AVIS_MAX_BREAKPOINTS];
    int                 nextBpId;
    int                 pendingRestoreBpIdx;
    int                 userSingleStep;

    DEBUG_EVENT         lastRawEvent;
    int                 hasPendingContinue;
    AVIS_DBG_EVENT_KIND lastKind;
    DWORD               lastExceptionCode;
    DWORD64             lastExceptionAddr;
    char                lastEventText[1024];
    char                curSourceFile[MAX_PATH];
    int                 curSourceLine;
    char                curSymbolName[256];

    DBG_STACK_FRAME     frames[AVIS_MAX_FRAMES];
    int                 frameCount;

    char**              logLines;
    int                 logCount;
    int                 logCap;
} DBG_SESSION_OBJ;

/* avis_msvcex_log.c */
void AvisDbg_LogAppend(DBG_SESSION_OBJ* sess, const char* fmt, ...);
void AvisDbg_ResolveLocation(DBG_SESSION_OBJ* sess, DWORD64 addr, char* outSym, size_t symSz, char* outFile, size_t fileSz, int* outLine);
void AvisDbg_ReadRemoteDebugString(DBG_SESSION_OBJ* sess, const OUTPUT_DEBUG_STRING_INFO* info, char* outBuf, size_t outSz);

/* avis_msvcex_session.c */
void AvisDbg_ArmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp);
void AvisDbg_DisarmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp);
void AvisDbg_ResolvePendingLineBreakpoints(DBG_SESSION_OBJ* sess);
int  AvisDbg_FindBreakpointByAddr(DBG_SESSION_OBJ* sess, DWORD64 addr);
void AvisDbg_InitSymbolsForProcess(DBG_SESSION_OBJ* sess, HANDLE hProc, HANDLE hFile, DWORD64 baseAddr, const char* imageName);

#endif /* AVIS_MSVCEX_INTERNAL_H */
