#include "atdl_internal.h"
#include <wchar.h>
#include <stdio.h>

uint64_t Atdl_SpawnProcessW(
    const AVIS_WCHAR* wExePath,
    const AVIS_WCHAR* wArgs,
    const AVIS_WCHAR* wWorkDir,
    uint32_t timeoutMs,
    int hiddenWindow
)
{
    if (!wExePath || !wExePath[0]) {
        return 0;
    }

    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_PROCESS, timeoutMs);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    if (wArgs && wArgs[0]) {
        _snwprintf_s(slot->cmdLine, ATDL_MAX_CMD, _TRUNCATE, L"\"%s\" %s", wExePath, wArgs);
    } else {
        _snwprintf_s(slot->cmdLine, ATDL_MAX_CMD, _TRUNCATE, L"\"%s\"", wExePath);
    }

    if (wWorkDir && wWorkDir[0]) {
        wcsncpy_s(slot->workDir, MAX_PATH, wWorkDir, _TRUNCATE);
    }

    STARTUPINFOW si;
    PROCESS_INFORMATION pi;
    ZeroMemory(&si, sizeof(si));
    ZeroMemory(&pi, sizeof(pi));
    si.cb = sizeof(si);
    if (hiddenWindow) {
        si.dwFlags |= STARTF_USESHOWWINDOW;
        si.wShowWindow = SW_HIDE;
    }

    DWORD flags = hiddenWindow ? CREATE_NO_WINDOW : 0;
    LPCWSTR pDir = (slot->workDir[0] != L'\0') ? slot->workDir : NULL;

    BOOL created = CreateProcessW(
        NULL,
        slot->cmdLine,
        NULL,
        NULL,
        FALSE,
        flags,
        NULL,
        pDir,
        &si,
        &pi
    );

    if (!created) {
        slot->inUse = 0;
        AtdlInternal_Unlock();
        return 0;
    }

    CloseHandle(pi.hThread);
    slot->rec.nativeHandle = (AVIS_HANDLE)pi.hProcess;
    slot->rec.osId         = pi.dwProcessId;
    slot->rec.state        = ATDL_STATE_RUNNING;
    slot->rec.startTickMs  = GetTickCount64();

    uint64_t slotId = slot->rec.slotId;
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return slotId;
}

uint64_t Atdl_AttachProcess(uint32_t pid, uint32_t timeoutMs)
{
    HANDLE hProc = OpenProcess(PROCESS_QUERY_INFORMATION | PROCESS_TERMINATE | SYNCHRONIZE, FALSE, pid);
    if (!hProc) {
        return 0;
    }

    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_PROCESS, timeoutMs);
    if (!slot) {
        CloseHandle(hProc);
        AtdlInternal_Unlock();
        return 0;
    }

    slot->rec.nativeHandle = (AVIS_HANDLE)hProc;
    slot->rec.osId         = pid;
    slot->rec.state        = ATDL_STATE_RUNNING;
    slot->rec.startTickMs  = GetTickCount64();

    uint64_t slotId = slot->rec.slotId;
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return slotId;
}

int Atdl_WaitSlot(uint64_t slotId, uint32_t waitMs)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return ATDL_STATE_ERROR;
    }

    if (slot->rec.state != ATDL_STATE_RUNNING) {
        int st = (int)slot->rec.state;
        AtdlInternal_Unlock();
        return st;
    }

    HANDLE hObj = (HANDLE)slot->rec.nativeHandle;
    uint32_t objType = slot->rec.objType;
    uint64_t startTick = slot->rec.startTickMs;
    uint64_t maxTimeout = slot->rec.timeoutMs;
    AtdlInternal_Unlock();

    if (!hObj) {
        return ATDL_STATE_ERROR;
    }

    DWORD res = WaitForSingleObject(hObj, waitMs);

    AtdlInternal_Lock();
    slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return ATDL_STATE_ERROR;
    }

    if (res == WAIT_OBJECT_0) {
        DWORD code = 0;
        if (objType == ATDL_OBJ_PROCESS) {
            GetExitCodeProcess(hObj, &code);
        } else if (objType == ATDL_OBJ_THREAD) {
            GetExitCodeThread(hObj, &code);
        }
        slot->rec.exitCode = code;
        slot->rec.state    = ATDL_STATE_COMPLETED;
        AtdlInternal_SyncSlot(slot);
        AtdlInternal_Unlock();
        return ATDL_STATE_COMPLETED;
    }

    if (maxTimeout > 0 && (GetTickCount64() - startTick) >= maxTimeout) {
        if (objType == ATDL_OBJ_PROCESS) {
            TerminateProcess(hObj, 0xDEAD);
        }
        slot->rec.exitCode = 0xDEAD;
        slot->rec.state    = ATDL_STATE_TIMEOUT;
        AtdlInternal_SyncSlot(slot);
        AtdlInternal_Unlock();
        return ATDL_STATE_TIMEOUT;
    }

    AtdlInternal_Unlock();
    return ATDL_STATE_RUNNING;
}

int Atdl_TerminateSlot(uint64_t slotId, uint32_t exitCode)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot || !slot->rec.nativeHandle) {
        AtdlInternal_Unlock();
        return 0;
    }

    BOOL ok = FALSE;
    if (slot->rec.objType == ATDL_OBJ_PROCESS) {
        ok = TerminateProcess((HANDLE)slot->rec.nativeHandle, exitCode);
    } else if (slot->rec.objType == ATDL_OBJ_THREAD) {
        ok = TerminateThread((HANDLE)slot->rec.nativeHandle, exitCode);
    }

    if (ok) {
        slot->rec.exitCode = exitCode;
        slot->rec.state    = ATDL_STATE_TERMINATED;
        AtdlInternal_SyncSlot(slot);
    }

    AtdlInternal_Unlock();
    return ok ? 1 : 0;
}

uint32_t Atdl_GetProcessId(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    uint32_t pid = (slot && slot->rec.objType == ATDL_OBJ_PROCESS) ? slot->rec.osId : 0;
    AtdlInternal_Unlock();
    return pid;
}
