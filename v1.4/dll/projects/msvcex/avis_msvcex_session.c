#ifndef AVIS_MSVCEX_EXPORTS
#define AVIS_MSVCEX_EXPORTS
#endif

#include "avis_msvcex_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static int PatchMemoryByte(HANDLE hProc, DWORD64 addr, BYTE newByte, BYTE* outOldByte)
{
    DWORD oldProt = 0;
    SIZE_T rw = 0;
    BYTE cur = 0;

    if (!hProc || addr == 0) return 0;
    if (!ReadProcessMemory(hProc, (LPCVOID)addr, &cur, 1, &rw) || rw != 1) return 0;
    if (outOldByte) *outOldByte = cur;

    VirtualProtectEx(hProc, (LPVOID)addr, 1, PAGE_EXECUTE_READWRITE, &oldProt);
    if (!WriteProcessMemory(hProc, (LPVOID)addr, &newByte, 1, &rw) || rw != 1) {
        VirtualProtectEx(hProc, (LPVOID)addr, 1, oldProt, &oldProt);
        return 0;
    }
    FlushInstructionCache(hProc, (LPCVOID)addr, 1);
    VirtualProtectEx(hProc, (LPVOID)addr, 1, oldProt, &oldProt);
    return 1;
}

void AvisDbg_ArmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp)
{
    if (!sess || !sess->hProcess || !bp || !bp->active || bp->enabled || bp->address == 0) return;
    if (PatchMemoryByte(sess->hProcess, bp->address, 0xCC, &bp->origByte)) {
        bp->enabled = 1;
    }
}

void AvisDbg_DisarmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp)
{
    if (!sess || !sess->hProcess || !bp || !bp->active || !bp->enabled || bp->address == 0) return;
    if (PatchMemoryByte(sess->hProcess, bp->address, bp->origByte, NULL)) {
        bp->enabled = 0;
    }
}

void AvisDbg_ResolvePendingLineBreakpoints(DBG_SESSION_OBJ* sess)
{
    int i;
    if (!sess || !sess->symbolsReady) return;

    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        DBG_BP_ENTRY* bp = &sess->bps[i];
        if (bp->active && bp->address == 0 && bp->sourceFile[0] && bp->lineNumber > 0) {
            IMAGEHLP_LINE64 lineInfo;
            LONG disp = 0;
            ZeroMemory(&lineInfo, sizeof(lineInfo));
            lineInfo.SizeOfStruct = sizeof(IMAGEHLP_LINE64);
            if (SymGetLineFromName64(sess->hProcess, NULL, bp->sourceFile, (DWORD)bp->lineNumber, &disp, &lineInfo)) {
                bp->address = lineInfo.Address;
                AvisDbg_ArmBreakpointEntry(sess, bp);
                AvisDbg_LogAppend(sess, "[BP #%d] Resolved %s:%d -> 0x%016llx", bp->id, bp->sourceFile, bp->lineNumber, (unsigned long long)bp->address);
            }
        } else if (bp->active && bp->address != 0 && !bp->enabled) {
            AvisDbg_ArmBreakpointEntry(sess, bp);
        }
    }
}

int AvisDbg_FindBreakpointByAddr(DBG_SESSION_OBJ* sess, DWORD64 addr)
{
    int i;
    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (sess->bps[i].active && sess->bps[i].address == addr) return i;
    }
    return -1;
}

void AvisDbg_InitSymbolsForProcess(DBG_SESSION_OBJ* sess, HANDLE hProc, HANDLE hFile, DWORD64 baseAddr, const char* imageName)
{
    if (!sess->symbolsReady) {
        SymSetOptions(SYMOPT_LOAD_LINES | SYMOPT_UNDNAME | SYMOPT_DEFERRED_LOADS);
        if (SymInitialize(hProc, sess->symbolPaths[0] ? sess->symbolPaths : NULL, FALSE)) {
            sess->symbolsReady = 1;
        }
    }
    if (sess->symbolsReady) {
        SymLoadModuleEx(hProc, hFile, imageName, NULL, baseAddr, 0, NULL, 0);
        AvisDbg_ResolvePendingLineBreakpoints(sess);
    }
}

AVIS_MSVCEX_API AVIS_DBG_SESSION AvisDbg_CreateSession(
    const char* targetExePath,
    const char* cmdLineArgs,
    const char* workDir,
    const char* symbolSearchPaths)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)calloc(1, sizeof(DBG_SESSION_OBJ));
    if (!sess) return NULL;

    if (targetExePath)     strncpy_s(sess->targetExe, sizeof(sess->targetExe), targetExePath, _TRUNCATE);
    if (cmdLineArgs)       strncpy_s(sess->cmdArgs, sizeof(sess->cmdArgs), cmdLineArgs, _TRUNCATE);
    if (workDir)           strncpy_s(sess->workDir, sizeof(sess->workDir), workDir, _TRUNCATE);
    if (symbolSearchPaths) strncpy_s(sess->symbolPaths, sizeof(sess->symbolPaths), symbolSearchPaths, _TRUNCATE);

    sess->nextBpId = 1;
    sess->pendingRestoreBpIdx = -1;
    return (AVIS_DBG_SESSION)sess;
}

AVIS_MSVCEX_API void AvisDbg_AddSymbolPath(AVIS_DBG_SESSION session, const char* dirPath)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    if (!sess || !dirPath || !*dirPath) return;

    if (sess->symbolPaths[0]) {
        strncat_s(sess->symbolPaths, sizeof(sess->symbolPaths), ";", _TRUNCATE);
    }
    strncat_s(sess->symbolPaths, sizeof(sess->symbolPaths), dirPath, _TRUNCATE);

    if (sess->symbolsReady && sess->hProcess) {
        SymSetSearchPath(sess->hProcess, sess->symbolPaths);
        AvisDbg_ResolvePendingLineBreakpoints(sess);
    }
}

AVIS_MSVCEX_API int AvisDbg_Launch(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    STARTUPINFOA si;
    PROCESS_INFORMATION pi;
    char fullCmd[4096];

    if (!sess || !sess->targetExe[0] || sess->running) return 0;

    ZeroMemory(&si, sizeof(si));
    si.cb = sizeof(si);
    ZeroMemory(&pi, sizeof(pi));

    if (sess->cmdArgs[0]) {
        snprintf(fullCmd, sizeof(fullCmd), "\"%s\" %s", sess->targetExe, sess->cmdArgs);
    } else {
        snprintf(fullCmd, sizeof(fullCmd), "\"%s\"", sess->targetExe);
    }

    if (!CreateProcessA(
            sess->targetExe,
            fullCmd,
            NULL,
            NULL,
            FALSE,
            DEBUG_ONLY_THIS_PROCESS | CREATE_NEW_CONSOLE,
            NULL,
            sess->workDir[0] ? sess->workDir : NULL,
            &si,
            &pi)) {
        AvisDbg_LogAppend(sess, "[ERROR] CreateProcessA failed (err=%lu)", GetLastError());
        return 0;
    }

    sess->hProcess = pi.hProcess;
    sess->hMainThread = pi.hThread;
    sess->processId = pi.dwProcessId;
    sess->activeThreadId = pi.dwThreadId;
    sess->running = 1;
    sess->initialBpSeen = 0;

    AvisDbg_LogAppend(sess, "[DBG] Launched PID=%lu (%s)", sess->processId, sess->targetExe);
    return 1;
}

AVIS_MSVCEX_API int AvisDbg_Attach(AVIS_DBG_SESSION session, DWORD pid)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    if (!sess || pid == 0 || sess->running) return 0;

    if (!DebugActiveProcess(pid)) {
        AvisDbg_LogAppend(sess, "[ERROR] DebugActiveProcess(%lu) failed (err=%lu)", pid, GetLastError());
        return 0;
    }

    sess->processId = pid;
    sess->hProcess = OpenProcess(PROCESS_ALL_ACCESS, FALSE, pid);
    sess->running = 1;
    sess->initialBpSeen = 0;
    AvisDbg_LogAppend(sess, "[DBG] Attached to PID=%lu", pid);
    return 1;
}

AVIS_MSVCEX_API void AvisDbg_Terminate(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    if (!sess) return;

    if (sess->hProcess && sess->running) {
        TerminateProcess(sess->hProcess, 1);
    }
    if (sess->symbolsReady && sess->hProcess) {
        SymCleanup(sess->hProcess);
        sess->symbolsReady = 0;
    }
    if (sess->hMainThread) {
        CloseHandle(sess->hMainThread);
        sess->hMainThread = NULL;
    }
    if (sess->hProcess) {
        CloseHandle(sess->hProcess);
        sess->hProcess = NULL;
    }
    sess->running = 0;
}

AVIS_MSVCEX_API void AvisDbg_FreeSession(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    if (!sess) return;
    AvisDbg_Terminate(session);
    AvisDbg_ClearLog(session);
    free(sess);
}

AVIS_MSVCEX_API DWORD AvisDbg_GetProcessId(AVIS_DBG_SESSION session) { return session ? ((DBG_SESSION_OBJ*)session)->processId : 0; }
AVIS_MSVCEX_API int   AvisDbg_IsRunning(AVIS_DBG_SESSION session)  { return session ? ((DBG_SESSION_OBJ*)session)->running : 0; }

AVIS_MSVCEX_API int AvisDbg_AddBreakpointByLine(AVIS_DBG_SESSION session, const char* sourceFile, int lineNumber)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    int i;
    if (!sess || !sourceFile || !*sourceFile || lineNumber <= 0) return -1;

    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (!sess->bps[i].active) {
            DBG_BP_ENTRY* bp = &sess->bps[i];
            ZeroMemory(bp, sizeof(DBG_BP_ENTRY));
            bp->id = sess->nextBpId++;
            bp->active = 1;
            strncpy_s(bp->sourceFile, sizeof(bp->sourceFile), sourceFile, _TRUNCATE);
            bp->lineNumber = lineNumber;
            if (sess->symbolsReady) {
                AvisDbg_ResolvePendingLineBreakpoints(sess);
            }
            return bp->id;
        }
    }
    return -1;
}

AVIS_MSVCEX_API int AvisDbg_AddBreakpointByAddr(AVIS_DBG_SESSION session, DWORD64 address)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    int i;
    if (!sess || address == 0) return -1;

    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (!sess->bps[i].active) {
            DBG_BP_ENTRY* bp = &sess->bps[i];
            ZeroMemory(bp, sizeof(DBG_BP_ENTRY));
            bp->id = sess->nextBpId++;
            bp->active = 1;
            bp->address = address;
            if (sess->running) {
                AvisDbg_ArmBreakpointEntry(sess, bp);
            }
            return bp->id;
        }
    }
    return -1;
}

AVIS_MSVCEX_API int AvisDbg_RemoveBreakpoint(AVIS_DBG_SESSION session, int bpId)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    int i;
    if (!sess) return 0;
    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (sess->bps[i].active && sess->bps[i].id == bpId) {
            AvisDbg_DisarmBreakpointEntry(sess, &sess->bps[i]);
            sess->bps[i].active = 0;
            return 1;
        }
    }
    return 0;
}

AVIS_MSVCEX_API void AvisDbg_ClearAllBreakpoints(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    int i;
    if (!sess) return;
    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (sess->bps[i].active) {
            AvisDbg_DisarmBreakpointEntry(sess, &sess->bps[i]);
            sess->bps[i].active = 0;
        }
    }
}
