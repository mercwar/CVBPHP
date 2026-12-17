#include "atdl_internal.h"
#include <wchar.h>
#include <stdio.h>

static DWORD WINAPI AtdlWorkerThreadProc(LPVOID lpParam)
{
    uint64_t slotId = (uint64_t)(uintptr_t)lpParam;
    WCHAR localCmd[ATDL_MAX_CMD];
    WCHAR localDir[MAX_PATH];
    int aptModel = ATDL_APT_MTA;

    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return 1;
    }
    wcsncpy_s(localCmd, ATDL_MAX_CMD, slot->cmdLine, _TRUNCATE);
    wcsncpy_s(localDir, MAX_PATH, slot->workDir, _TRUNCATE);
    aptModel = slot->aptModel;
    AtdlInternal_Unlock();

    DWORD coInit = (aptModel == ATDL_APT_STA) ? COINIT_APARTMENTTHREADED : COINIT_MULTITHREADED;
    HRESULT hr = CoInitializeEx(NULL, coInit);

    SECURITY_ATTRIBUTES sa;
    ZeroMemory(&sa, sizeof(sa));
    sa.nLength = sizeof(sa);
    sa.bInheritHandle = TRUE;

    HANDLE hReadPipe = NULL, hWritePipe = NULL;
    DWORD exitCode = 0;

    if (CreatePipe(&hReadPipe, &hWritePipe, &sa, 0)) {
        SetHandleInformation(hReadPipe, HANDLE_FLAG_INHERIT, 0);

        WCHAR fullCmd[ATDL_MAX_CMD + 32];
        _snwprintf_s(fullCmd, ATDL_MAX_CMD + 32, _TRUNCATE, L"cmd.exe /c %s", localCmd);

        STARTUPINFOW si;
        PROCESS_INFORMATION pi;
        ZeroMemory(&si, sizeof(si));
        ZeroMemory(&pi, sizeof(pi));
        si.cb = sizeof(si);
        si.dwFlags = STARTF_USESTDHANDLES | STARTF_USESHOWWINDOW;
        si.hStdOutput = hWritePipe;
        si.hStdError  = hWritePipe;
        si.wShowWindow = SW_HIDE;

        LPCWSTR pDir = (localDir[0] != L'\0') ? localDir : NULL;
        if (CreateProcessW(NULL, fullCmd, NULL, NULL, TRUE, CREATE_NO_WINDOW, NULL, pDir, &si, &pi)) {
            CloseHandle(hWritePipe);
            hWritePipe = NULL;

            AtdlInternal_Lock();
            slot = AtdlInternal_FindSlot(slotId);
            if (slot) {
                AtdlInternal_CapturePipe(hReadPipe, slot);
            }
            AtdlInternal_Unlock();

            WaitForSingleObject(pi.hProcess, INFINITE);
            GetExitCodeProcess(pi.hProcess, &exitCode);
            CloseHandle(pi.hProcess);
            CloseHandle(pi.hThread);
        }

        if (hWritePipe) CloseHandle(hWritePipe);
        if (hReadPipe)  CloseHandle(hReadPipe);
    }

    if (SUCCEEDED(hr)) {
        CoUninitialize();
    }

    AtdlInternal_Lock();
    slot = AtdlInternal_FindSlot(slotId);
    if (slot) {
        slot->rec.exitCode = exitCode;
        slot->rec.state    = ATDL_STATE_COMPLETED;
        AtdlInternal_SyncSlot(slot);
    }
    AtdlInternal_Unlock();

    return exitCode;
}

uint64_t Atdl_CreateWorkerThreadW(
    const AVIS_WCHAR* wCommandLine,
    const AVIS_WCHAR* wWorkDir,
    int apartmentModel,
    uint32_t timeoutMs
)
{
    if (!wCommandLine || !wCommandLine[0]) {
        return 0;
    }

    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_THREAD, timeoutMs);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    slot->aptModel = apartmentModel;
    wcsncpy_s(slot->cmdLine, ATDL_MAX_CMD, wCommandLine, _TRUNCATE);
    if (wWorkDir && wWorkDir[0]) {
        wcsncpy_s(slot->workDir, MAX_PATH, wWorkDir, _TRUNCATE);
    }

    uint64_t slotId = slot->rec.slotId;
    DWORD tid = 0;
    HANDLE hThread = CreateThread(
        NULL,
        0,
        AtdlWorkerThreadProc,
        (LPVOID)(uintptr_t)slotId,
        CREATE_SUSPENDED,
        &tid
    );

    if (!hThread) {
        slot->inUse = 0;
        AtdlInternal_Unlock();
        return 0;
    }

    slot->rec.nativeHandle = (AVIS_HANDLE)hThread;
    slot->rec.osId         = tid;
    slot->rec.state        = ATDL_STATE_RUNNING;
    slot->rec.startTickMs  = GetTickCount64();
    AtdlInternal_SyncSlot(slot);

    ResumeThread(hThread);
    AtdlInternal_Unlock();
    return slotId;
}

int Atdl_SuspendThread(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot || slot->rec.objType != ATDL_OBJ_THREAD || !slot->rec.nativeHandle) {
        AtdlInternal_Unlock();
        return -1;
    }
    DWORD prev = SuspendThread((HANDLE)slot->rec.nativeHandle);
    AtdlInternal_Unlock();
    return (int)prev;
}

int Atdl_ResumeThread(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot || slot->rec.objType != ATDL_OBJ_THREAD || !slot->rec.nativeHandle) {
        AtdlInternal_Unlock();
        return -1;
    }
    DWORD prev = ResumeThread((HANDLE)slot->rec.nativeHandle);
    AtdlInternal_Unlock();
    return (int)prev;
}

uint32_t Atdl_GetThreadId(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    uint32_t tid = (slot && slot->rec.objType == ATDL_OBJ_THREAD) ? slot->rec.osId : 0;
    AtdlInternal_Unlock();
    return tid;
}
