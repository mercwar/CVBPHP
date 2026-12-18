#ifndef AVIS_MSVCEX_EXPORTS
#define AVIS_MSVCEX_EXPORTS
#endif

#include "avis_msvcex_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static void HandleBreakpointOrException(DBG_SESSION_OBJ* sess, const DEBUG_EVENT* de, DWORD timeoutMs, int* outReenter)
{
    DWORD code = de->u.Exception.ExceptionRecord.ExceptionCode;
    DWORD64 addr = (DWORD64)de->u.Exception.ExceptionRecord.ExceptionAddress;

    *outReenter = 0;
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
        int bpIdx = AvisDbg_FindBreakpointByAddr(sess, addr);
        if (bpIdx >= 0) {
            HANDLE hThread = OpenThread(THREAD_ALL_ACCESS, FALSE, de->dwThreadId);
            if (hThread) {
                CONTEXT ctx;
                ZeroMemory(&ctx, sizeof(ctx));
                ctx.ContextFlags = CONTEXT_CONTROL;
                if (GetThreadContext(hThread, &ctx)) {
                    ctx.Rip -= 1;
                    ctx.EFlags |= 0x100;
                    SetThreadContext(hThread, &ctx);
                }
                CloseHandle(hThread);
            }
            AvisDbg_DisarmBreakpointEntry(sess, &sess->bps[bpIdx]);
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
            AvisDbg_ArmBreakpointEntry(sess, &sess->bps[sess->pendingRestoreBpIdx]);
            sess->pendingRestoreBpIdx = -1;
        }
        if (sess->userSingleStep) {
            sess->userSingleStep = 0;
            sess->lastKind = AVIS_DBG_EVT_SINGLE_STEP;
            snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Stepped to %s (%s:%d)",
                sess->curSymbolName, sess->curSourceFile, sess->curSourceLine);
        } else {
            ContinueDebugEvent(de->dwProcessId, de->dwThreadId, DBG_CONTINUE);
            sess->hasPendingContinue = 0;
            *outReenter = 1;
            (void)timeoutMs;
        }
    } else {
        sess->lastKind = AVIS_DBG_EVT_EXCEPTION;
        snprintf(sess->lastEventText, sizeof(sess->lastEventText), "Exception 0x%08lX at %s (%s:%d) [firstChance=%lu]",
            code, sess->curSymbolName, sess->curSourceFile, sess->curSourceLine, de->u.Exception.dwFirstChance);
        AvisDbg_LogAppend(sess, "[EXC] %s", sess->lastEventText);
    }
}

AVIS_MSVCEX_API int AvisDbg_WaitForEvent(AVIS_DBG_SESSION session, DWORD timeoutMs)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    DEBUG_EVENT de;

    if (!sess || !sess->running) return 0;

    while (1) {
        int reenter = 0;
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
            case CREATE_PROCESS_DEBUG_EVENT:
                sess->lastKind = AVIS_DBG_EVT_PROCESS_START;
                if (!sess->hProcess) sess->hProcess = de.u.CreateProcessInfo.hProcess;
                AvisDbg_InitSymbolsForProcess(
                    sess,
                    sess->hProcess,
                    de.u.CreateProcessInfo.hFile,
                    (DWORD64)de.u.CreateProcessInfo.lpBaseOfImage,
                    sess->targetExe
                );
                if (de.u.CreateProcessInfo.hFile) CloseHandle(de.u.CreateProcessInfo.hFile);
                AvisDbg_LogAppend(sess, "[EVT] Process created (base=0x%016llx)", (unsigned long long)de.u.CreateProcessInfo.lpBaseOfImage);
                return 1;

            case EXIT_PROCESS_DEBUG_EVENT:
                sess->lastKind = AVIS_DBG_EVT_PROCESS_EXIT;
                sess->lastExceptionCode = de.u.ExitProcess.dwExitCode;
                sess->running = 0;
                AvisDbg_LogAppend(sess, "[EVT] Process exited (code=%lu)", de.u.ExitProcess.dwExitCode);
                return 1;

            case LOAD_DLL_DEBUG_EVENT:
                sess->lastKind = AVIS_DBG_EVT_DLL_LOAD;
                sess->lastExceptionAddr = (DWORD64)de.u.LoadDll.lpBaseOfDll;
                if (sess->symbolsReady) {
                    SymLoadModuleEx(sess->hProcess, de.u.LoadDll.hFile, NULL, NULL, (DWORD64)de.u.LoadDll.lpBaseOfDll, 0, NULL, 0);
                    AvisDbg_ResolvePendingLineBreakpoints(sess);
                }
                if (de.u.LoadDll.hFile) CloseHandle(de.u.LoadDll.hFile);
                return 1;

            case UNLOAD_DLL_DEBUG_EVENT:
                sess->lastKind = AVIS_DBG_EVT_DLL_UNLOAD;
                sess->lastExceptionAddr = (DWORD64)de.u.UnloadDll.lpBaseOfDll;
                if (sess->symbolsReady) {
                    SymUnloadModule64(sess->hProcess, (DWORD64)de.u.UnloadDll.lpBaseOfDll);
                }
                return 1;

            case OUTPUT_DEBUG_STRING_EVENT:
                sess->lastKind = AVIS_DBG_EVT_OUTPUT_STRING;
                AvisDbg_ReadRemoteDebugString(sess, &de.u.DebugString, sess->lastEventText, sizeof(sess->lastEventText));
                AvisDbg_LogAppend(sess, "[ODS] %s", sess->lastEventText);
                return 1;

            case EXCEPTION_DEBUG_EVENT:
                HandleBreakpointOrException(sess, &de, timeoutMs, &reenter);
                if (!reenter) return 1;
                break;

            default:
                return 1;
        }
    }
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

AVIS_MSVCEX_API AVIS_DBG_EVENT_KIND AvisDbg_GetEventKind(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->lastKind : AVIS_DBG_EVT_NONE;
}

AVIS_MSVCEX_API DWORD AvisDbg_GetEventThreadId(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->activeThreadId : 0;
}

AVIS_MSVCEX_API DWORD AvisDbg_GetExceptionCode(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->lastExceptionCode : 0;
}

AVIS_MSVCEX_API DWORD64 AvisDbg_GetExceptionAddress(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->lastExceptionAddr : 0;
}

AVIS_MSVCEX_API const char* AvisDbg_GetEventText(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->lastEventText : "";
}

AVIS_MSVCEX_API const char* AvisDbg_GetCurrentSourceFile(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->curSourceFile : "";
}

AVIS_MSVCEX_API int AvisDbg_GetCurrentSourceLine(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->curSourceLine : 0;
}

AVIS_MSVCEX_API const char* AvisDbg_GetCurrentSymbolName(AVIS_DBG_SESSION session)
{
    return session ? ((DBG_SESSION_OBJ*)session)->curSymbolName : "";
}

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
AVIS_MSVCEX_API int AvisDbg_GetFrameCount(AVIS_DBG_SESSION session)
{
return session ? ((DBG_SESSION_OBJ*)session)->frameCount : 0;
}
AVIS_MSVCEX_API DWORD64 AvisDbg_GetFrameAddress(AVIS_DBG_SESSION session, int i)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
return (sess && i >= 0 && i < sess->frameCount) ? sess->frames[i].address : 0;
}
AVIS_MSVCEX_API const char* AvisDbg_GetFrameSymbol(AVIS_DBG_SESSION session, int i)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
return (sess && i >= 0 && i < sess->frameCount) ? sess->frames[i].symbolName : "";
}
AVIS_MSVCEX_API const char* AvisDbg_GetFrameFile(AVIS_DBG_SESSION session, int i)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
return (sess && i >= 0 && i < sess->frameCount) ? sess->frames[i].fileName : "";
}
AVIS_MSVCEX_API int AvisDbg_GetFrameLine(AVIS_DBG_SESSION session, int i)
{
DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
return (sess && i >= 0 && i < sess->frameCount) ? sess->frames[i].lineNumber : 0;
}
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