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

static void ArmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp)
{
    if (!sess || !sess->hProcess || !bp || !bp->active || bp->enabled || bp->address == 0) return;
    if (PatchMemoryByte(sess->hProcess, bp->address, 0xCC, &bp->origByte)) {
        bp->enabled = 1;
    }
}

static void DisarmBreakpointEntry(DBG_SESSION_OBJ* sess, DBG_BP_ENTRY* bp)
{
    if (!sess || !sess->hProcess || !bp || !bp->active || !bp->enabled || bp->address == 0) return;
    if (PatchMemoryByte(sess->hProcess, bp->address, bp->origByte, NULL)) {
        bp->enabled = 0;
    }
}

static void ResolvePendingLineBreakpoints(DBG_SESSION_OBJ* sess)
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
                ArmBreakpointEntry(sess, bp);
                AvisDbg_LogAppend(sess, "[BP #%d] Resolved %s:%d -> 0x%016llx", bp->id, bp->sourceFile, bp->lineNumber, (unsigned long long)bp->address);
            }
        } else if (bp->active && bp->address != 0 && !bp->enabled) {
            ArmBreakpointEntry(sess, bp);
        }
    }
}

static int FindBreakpointByAddr(DBG_SESSION_OBJ* sess, DWORD64 addr)
{
    int i;
    for (i = 0; i < AVIS_MAX_BREAKPOINTS; i++) {
        if (sess->bps[i].active && sess->bps[i].address == addr) return i;
    }
    return -1;
}

static void InitSymbolsForProcess(DBG_SESSION_OBJ* sess, HANDLE hProc, HANDLE hFile, DWORD64 baseAddr, const char* imageName)
{
    if (!sess->symbolsReady) {
        SymSetOptions(SYMOPT_LOAD_LINES | SYMOPT_UNDNAME | SYMOPT_DEFERRED_LOADS);
        if (SymInitialize(hProc, sess->symbolPaths[0] ? sess->symbolPaths : NULL, FALSE)) {
            sess->symbolsReady = 1;
        }
    }
    if (sess->symbolsReady) {
        SymLoadModuleEx(hProc, hFile, imageName, NULL, baseAddr, 0, NULL, 0);
        ResolvePendingLineBreakpoints(sess);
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
        ResolvePendingLineBreakpoints(sess);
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
                ResolvePendingLineBreakpoints(sess);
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
                ArmBreakpointEntry(sess, bp);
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
            DisarmBreakpointEntry(sess, &sess->bps[i]);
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
            DisarmBreakpointEntry(sess, &sess->bps[i]);
            sess->bps[i].active = 0;
        }
    }
}

AVIS_MSVCEX_API int AvisDbg_WaitForEvent(AVIS_DBG_SESSION session, DWORD timeoutMs)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    DEBUG_EVENT de;

    if (!sess || !sess->running) return 0;

if (!WaitForDebugEvent(&de, timeoutMs)) {
return 0;
}
sess->lastRawEvent = de;
sess->hasPendingContinue = 1;
sess->activeThreadId = de.dwThreadId;
sess->lastKind = AVIS_DBG_EVT_NONE;
sess->lastExceptionCode = 0;
sess->lastExceptionAddr = 0;
sess->lastEventText[0] = '\0';
sess->curSourceFile[0] = '\0';
sess->curSourceLine = 0;
sess->curSymbolName[0] = '\0';
switch (de.dwDebugEventCode) {
case CREATE_PROCESS_DEBUG_EVENT: {
sess->lastKind = AVIS_DBG_EVT_PROCESS_START;
if (!sess->hProcess) sess->hProcess = de.u.CreateProcessInfo.hProcess;
InitSymbolsForProcess(
sess,
sess->hProcess,
de.u.CreateProcessInfo.hFile,
(DWORD64)de.u.CreateProcessInfo.lpBaseOfImage,
sess->targetExe
);
if (de.u.CreateProcessInfo.hFile) CloseHandle(de.u.CreateProcessInfo.hFile);
AvisDbg_LogAppend(sess, "[EVT] Process created (base=0x%016llx)", (unsigned long long)de.u.CreateProcessInfo.lpBaseOfImage);
break;
}
case EXIT_PROCESS_DEBUG_EVENT: {
sess->lastKind = AVIS_DBG_EVT_PROCESS_EXIT;
sess->lastExceptionCode = de.u.ExitProcess.dwExitCode;
sess->running = 0;
AvisDbg_LogAppend(sess, "[EVT] Process exited (code=%lu)", de.u.ExitProcess.dwExitCode);
break;
}
case LOAD_DLL_DEBUG_EVENT: {
sess->lastKind = AVIS_DBG_EVT_DLL_LOAD;
sess->lastExceptionAddr = (DWORD64)de.u.LoadDll.lpBaseOfDll;
if (sess->symbolsReady) {
SymLoadModuleEx(sess->hProcess, de.u.LoadDll.hFile, NULL, NULL, (DWORD64)de.u.LoadDll.lpBaseOfDll, 0, NULL, 0);
ResolvePendingLineBreakpoints(sess);
}
if (de.u.LoadDll.hFile) CloseHandle(de.u.LoadDll.hFile);
break;
}
case UNLOAD_DLL_DEBUG_EVENT: {
sess->lastKind = AVIS_DBG_EVT_DLL_UNLOAD;
sess->lastExceptionAddr = (DWORD64)de.u.UnloadDll.lpBaseOfDll;
if (sess->symbolsReady) {
SymUnloadModule64(sess->hProcess, (DWORD64)de.u.UnloadDll.lpBaseOfDll);
}
break;
}
case OUTPUT_DEBUG_STRING_EVENT: {
sess->lastKind = AVIS_DBG_EVT_OUTPUT_STRING;
AvisDbg_ReadRemoteDebugString(sess, &de.u.DebugString, sess->lastEventText, sizeof(sess->lastEventText));
AvisDbg_LogAppend(sess, "[ODS] %s", sess->lastEventText);
break;
}
case EXCEPTION_DEBUG_EVENT: {
DWORD code = de.u.Exception.ExceptionRecord.ExceptionCode;
DWORD64 addr = (DWORD64)de.u.Exception.ExceptionRecord.ExceptionAddress;
sess->lastExceptionCode = code;
sess->lastExceptionAddr = addr;
AvisDbg_ResolveLocation(
sess,
addr,
sess->curSymbolName,
sizeof(sess->curSymbolName),
sess->curSourceFile,
sizeof(sess->curSourceFile),
&sess->curSourceLine
);
if (code == EXCEPTION_BREAKPOINT) {
int bpIdx = FindBreakpointByAddr(sess, addr);
if (bpIdx >= 0) {
HANDLE hThread = OpenThread(THREAD_ALL_ACCESS, FALSE, de.dwThreadId);
if (hThread) {
CONTEXT ctx;
ZeroMemory(&ctx, sizeof(ctx));
ctx.ContextFlags = CONTEXT_CONTROL;
if (GetThreadContext(hThread, &ctx)) {
ctx.Rip -= 1;
ctx.EFlags |= 0x100; /* Trap flag to step over restored instruction /
SetThreadContext(hThread, &ctx);
}
CloseHandle(hThread);
}
DisarmBreakpointEntry(sess, &sess->bps[bpIdx]);
sess->pendingRestoreBpIdx = bpIdx;
sess->lastKind = AVIS_DBG_EVT_BREAKPOINT;
snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Breakpoint #%d hit at %s (%s:%d)",
sess->bps[bpIdx].id, sess->curSymbolName, sess->curSourceFile, sess->curSourceLine);
AvisDbg_LogAppend(sess, "[BP] %s", sess->lastEventText);
} else {
sess->lastKind = AVIS_DBG_EVT_BREAKPOINT;
if (!sess->initialBpSeen) {
sess->initialBpSeen = 1;
snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Loader initial breakpoint at 0x%016llx", (unsigned long long)addr);
} else {
snprintf(sess->lastEventText, sizeof(sess->lastEventText), "DebugBreak at %s", sess->curSymbolName);
}
}
} else if (code == EXCEPTION_SINGLE_STEP) {
if (sess->pendingRestoreBpIdx >= 0) {
ArmBreakpointEntry(sess, &sess->bps[sess->pendingRestoreBpIdx]);
sess->pendingRestoreBpIdx = -1;
}
if (sess->userSingleStep) {
sess->userSingleStep = 0;
sess->lastKind = AVIS_DBG_EVT_SINGLE_STEP;
snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Stepped to %s (%s:%d)",
sess->curSymbolName, sess->curSourceFile, sess->curSourceLine);
} else {
/ Internal step to re-arm breakpoint: auto-resume transparently */
ContinueDebugEvent(de.dwProcessId, de.dwThreadId, DBG_CONTINUE);
sess->hasPendingContinue = 0;
return AvisDbg_WaitForEvent(session, timeoutMs);
}
} else {
sess->lastKind = AVIS_DBG_EVT_EXCEPTION;
snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Exception 0x%08lX at %s (%s:%d) [firstChance=%lu]",
code, sess->curSymbolName, sess->curSourceFile, sess->curSourceLine, de.u.Exception.dwFirstChance);
AvisDbg_LogAppend(sess, "[EXC] %s", sess->lastEventText);
}
break;
}
default:
break;
}
return 1;
}
AVIS_MSVCEX_API int AvisDbg_Continue(AVIS_DBG_SESSION session, int handleException)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
DWORD status = DBG_CONTINUE;
if (!sess || !sess->hasPendingContinue) return 0;
if (sess->lastKind == AVIS_DBG_EVT_EXCEPTION && !handleException) {
status = DBG_EXCEPTION_NOT_HANDLED;
}
sess->hasPendingContinue = 0;
return ContinueDebugEvent(sess->lastRawEvent.dwProcessId, sess->lastRawEvent.dwThreadId, status) ? 1 : 0;
}
AVIS_MSVCEX_API int AvisDbg_StepInto(AVIS_DBG_SESSION session)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
HANDLE hThread;
if (!sess || !sess->hasPendingContinue) return 0;
hThread = OpenThread(THREAD_ALL_ACCESS, FALSE, sess->activeThreadId);
if (hThread) {
CONTEXT ctx;
ZeroMemory(&ctx, sizeof(ctx));
ctx.ContextFlags = CONTEXT_CONTROL;
if (GetThreadContext(hThread, &ctx)) {
ctx.EFlags |= 0x100;
SetThreadContext(hThread, &ctx);
}
CloseHandle(hThread);
}
sess->userSingleStep = 1;
return AvisDbg_Continue(session, 1);
}
AVIS_MSVCEX_API AVIS_DBG_EVENT_KIND AvisDbg_GetEventKind(AVIS_DBG_SESSION session)         { return session ? ((DBG_SESSION_OBJ*)session)->lastKind : AVIS_DBG_EVT_NONE; }
AVIS_MSVCEX_API DWORD               AvisDbg_GetEventThreadId(AVIS_DBG_SESSION session)     { return session ? ((DBG_SESSION_OBJ*)session)->activeThreadId : 0; }
AVIS_MSVCEX_API DWORD               AvisDbg_GetExceptionCode(AVIS_DBG_SESSION session)     { return session ? ((DBG_SESSION_OBJ*)session)->lastExceptionCode : 0; }
AVIS_MSVCEX_API DWORD64             AvisDbg_GetExceptionAddress(AVIS_DBG_SESSION session)  { return session ? ((DBG_SESSION_OBJ*)session)->lastExceptionAddr : 0; }
AVIS_MSVCEX_API const char*         AvisDbg_GetEventText(AVIS_DBG_SESSION session)         { return session ? ((DBG_SESSION_OBJ*)session)->lastEventText : ""; }
AVIS_MSVCEX_API const char*         AvisDbg_GetCurrentSourceFile(AVIS_DBG_SESSION session) { return session ? ((DBG_SESSION_OBJ*)session)->curSourceFile : ""; }
AVIS_MSVCEX_API int                 AvisDbg_GetCurrentSourceLine(AVIS_DBG_SESSION session) { return session ? ((DBG_SESSION_OBJ*)session)->curSourceLine : 0; }
AVIS_MSVCEX_API const char*         AvisDbg_GetCurrentSymbolName(AVIS_DBG_SESSION session) { return session ? ((DBG_SESSION_OBJ*)session)->curSymbolName : ""; }
AVIS_MSVCEX_API int AvisDbg_CaptureCallStack(AVIS_DBG_SESSION session, int maxFrames)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
HANDLE hThread;
CONTEXT ctx;
STACKFRAME64 sf;
int limit;
if (!sess || !sess->hProcess || !sess->symbolsReady) return 0;
sess->frameCount = 0;
limit = (maxFrames > 0 && maxFrames < AVIS_MAX_FRAMES) ? maxFrames : AVIS_MAX_FRAMES;
hThread = OpenThread(THREAD_ALL_ACCESS, FALSE, sess->activeThreadId);
if (!hThread) return 0;
ZeroMemory(&ctx, sizeof(ctx));
ctx.ContextFlags = CONTEXT_FULL;
if (!GetThreadContext(hThread, &ctx)) {
CloseHandle(hThread);
return 0;
}
ZeroMemory(&sf, sizeof(sf));
sf.AddrPC.Offset = ctx.Rip;
sf.AddrPC.Mode = AddrModeFlat;
sf.AddrFrame.Offset = ctx.Rbp;
sf.AddrFrame.Mode = AddrModeFlat;
sf.AddrStack.Offset = ctx.Rsp;
sf.AddrStack.Mode = AddrModeFlat;
while (sess->frameCount < limit) {
DBG_STACK_FRAME* f;
if (!StackWalk64(
IMAGE_FILE_MACHINE_AMD64,
sess->hProcess,
hThread,
&sf,
&ctx,
NULL,
SymFunctionTableAccess64,
SymGetModuleBase64,
NULL)) {
break;
}
if (sf.AddrPC.Offset == 0) break;
f = &sess->frames[sess->frameCount++];
ZeroMemory(f, sizeof(DBG_STACK_FRAME));
f->address = sf.AddrPC.Offset;
AvisDbg_ResolveLocation(
sess,
f->address,
f->symbolName,
sizeof(f->symbolName),
f->fileName,
sizeof(f->fileName),
&f->lineNumber
);
}
CloseHandle(hThread);
return sess->frameCount;
}
AVIS_MSVCEX_API int         AvisDbg_GetFrameCount(AVIS_DBG_SESSION session)           { return session ? ((DBG_SESSION_OBJ*)session)->frameCount : 0; }
AVIS_MSVCEX_API DWORD64     AvisDbg_GetFrameAddress(AVIS_DBG_SESSION session, int i)    { return (session && i >= 0 && i < ((DBG_SESSION_OBJ*)session)->frameCount) ? ((DBG_SESSION_OBJ*)session)->frames[i].address : 0; }
AVIS_MSVCEX_API const char* AvisDbg_GetFrameSymbol(AVIS_DBG_SESSION session, int i)     { return (session && i >= 0 && i < ((DBG_SESSION_OBJ*)session)->frameCount) ? ((DBG_SESSION_OBJ*)session)->frames[i].symbolName : ""; }
AVIS_MSVCEX_API const char* AvisDbg_GetFrameFile(AVIS_DBG_SESSION session, int i)       { return (session && i >= 0 && i < ((DBG_SESSION_OBJ*)session)->frameCount) ? ((DBG_SESSION_OBJ*)session)->frames[i].fileName : ""; }
AVIS_MSVCEX_API int         AvisDbg_GetFrameLine(AVIS_DBG_SESSION session, int i)       { return (session && i >= 0 && i < ((DBG_SESSION_OBJ*)session)->frameCount) ? ((DBG_SESSION_OBJ*)session)->frames[i].lineNumber : 0; }
AVIS_MSVCEX_API DWORD64 AvisDbg_GetRegister(AVIS_DBG_SESSION session, const char* regName)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
HANDLE hThread;
CONTEXT ctx;
DWORD64 val = 0;
if (!sess || !regName || !sess->activeThreadId) return 0;
hThread = OpenThread(THREAD_GET_CONTEXT, FALSE, sess->activeThreadId);
if (!hThread) return 0;
ZeroMemory(&ctx, sizeof(ctx));
ctx.ContextFlags = CONTEXT_FULL;
if (GetThreadContext(hThread, &ctx)) {
if      (_stricmp(regName, "RIP") == 0) val = ctx.Rip;
else if (_stricmp(regName, "RSP") == 0) val = ctx.Rsp;
else if (_stricmp(regName, "RBP") == 0) val = ctx.Rbp;
else if (_stricmp(regName, "RAX") == 0) val = ctx.Rax;
else if (_stricmp(regName, "RBX") == 0) val = ctx.Rbx;
else if (_stricmp(regName, "RCX") == 0) val = ctx.Rcx;
else if (_stricmp(regName, "RDX") == 0) val = ctx.Rdx;
else if (_stricmp(regName, "RSI") == 0) val = ctx.Rsi;
else if (_stricmp(regName, "RDI") == 0) val = ctx.Rdi;
else if (_stricmp(regName, "R8")  == 0) val = ctx.R8;
else if (_stricmp(regName, "R9")  == 0) val = ctx.R9;
else if (_stricmp(regName, "R10") == 0) val = ctx.R10;
else if (_stricmp(regName, "R11") == 0) val = ctx.R11;
else if (_stricmp(regName, "R12") == 0) val = ctx.R12;
else if (_stricmp(regName, "R13") == 0) val = ctx.R13;
else if (_stricmp(regName, "R14") == 0) val = ctx.R14;
else if (_stricmp(regName, "R15") == 0) val = ctx.R15;
else if (_stricmp(regName, "EFLAGS") == 0) val = ctx.EFlags;
}
CloseHandle(hThread);
return val;
}
AVIS_MSVCEX_API size_t AvisDbg_ReadMemory(AVIS_DBG_SESSION session, DWORD64 address, void* outBuf, size_t size)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
SIZE_T readBytes = 0;
if (!sess || !sess->hProcess || !outBuf || size == 0) return 0;
if (!ReadProcessMemory(sess->hProcess, (LPCVOID)address, outBuf, size, &readBytes)) return 0;
return (size_t)readBytes;
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
(void)hinstDLL;
(void)fdwReason;
(void)lpvReserved;
return TRUE;
}