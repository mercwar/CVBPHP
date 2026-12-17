#include "atdl_internal.h"
#include <wchar.h>

uint64_t Atdl_CreateTimeout(uint32_t timeoutMs, int autoTerminateTargetSlot, uint64_t targetSlotId)
{
    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_TIMER, timeoutMs);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    slot->autoTerminateTarget = autoTerminateTargetSlot;
    slot->targetSlotId        = targetSlotId;
    slot->rec.state           = ATDL_STATE_RUNNING;
    slot->rec.startTickMs     = GetTickCount64();

    uint64_t slotId = slot->rec.slotId;
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return slotId;
}

int Atdl_ResetTimeout(uint64_t timerSlotId, uint32_t newTimeoutMs)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(timerSlotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    slot->rec.startTickMs = GetTickCount64();
    if (newTimeoutMs > 0) {
        slot->rec.timeoutMs = newTimeoutMs;
    }
    slot->rec.state = ATDL_STATE_RUNNING;
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return 1;
}

int Atdl_IsTimedOut(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    if (slot->rec.state == ATDL_STATE_TIMEOUT) {
        AtdlInternal_Unlock();
        return 1;
    }

    if (slot->rec.state == ATDL_STATE_RUNNING && slot->rec.timeoutMs > 0) {
        if ((GetTickCount64() - slot->rec.startTickMs) >= slot->rec.timeoutMs) {
            slot->rec.state = ATDL_STATE_TIMEOUT;
            AtdlInternal_SyncSlot(slot);
            AtdlInternal_Unlock();
            return 1;
        }
    }

    AtdlInternal_Unlock();
    return 0;
}

int Atdl_SweepTimeouts(void)
{
    int expiredCount = 0;
    ULONGLONG now = GetTickCount64();

    AtdlInternal_Lock();
    for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
        ATDL_INTERNAL_SLOT* slot = &g_atdlSlots[i];
        if (!slot->inUse || slot->rec.state != ATDL_STATE_RUNNING) {
            continue;
        }

        if ((slot->rec.objType == ATDL_OBJ_PROCESS || slot->rec.objType == ATDL_OBJ_THREAD) && slot->rec.nativeHandle) {
            DWORD waitRes = WaitForSingleObject((HANDLE)slot->rec.nativeHandle, 0);
            if (waitRes == WAIT_OBJECT_0) {
                DWORD code = 0;
                if (slot->rec.objType == ATDL_OBJ_PROCESS) {
                    GetExitCodeProcess((HANDLE)slot->rec.nativeHandle, &code);
                } else {
                    GetExitCodeThread((HANDLE)slot->rec.nativeHandle, &code);
                }
                slot->rec.exitCode = code;
                slot->rec.state    = ATDL_STATE_COMPLETED;
                AtdlInternal_SyncSlot(slot);
                continue;
            }
        }

        if (slot->rec.timeoutMs > 0 && (now - slot->rec.startTickMs) >= slot->rec.timeoutMs) {
            slot->rec.state = ATDL_STATE_TIMEOUT;
            expiredCount++;

            if (slot->rec.objType == ATDL_OBJ_PROCESS && slot->rec.nativeHandle) {
                TerminateProcess((HANDLE)slot->rec.nativeHandle, 0xDEAD);
                slot->rec.exitCode = 0xDEAD;
            } else if (slot->rec.objType == ATDL_OBJ_THREAD && slot->rec.nativeHandle) {
                TerminateThread((HANDLE)slot->rec.nativeHandle, 0xDEAD);
                slot->rec.exitCode = 0xDEAD;
            } else if (slot->rec.objType == ATDL_OBJ_TIMER && slot->autoTerminateTarget && slot->targetSlotId > 0) {
                ATDL_INTERNAL_SLOT* target = AtdlInternal_FindSlot(slot->targetSlotId);
                if (target && target->rec.state == ATDL_STATE_RUNNING && target->rec.nativeHandle) {
                    if (target->rec.objType == ATDL_OBJ_PROCESS) {
                        TerminateProcess((HANDLE)target->rec.nativeHandle, 0xDEAD);
                    } else if (target->rec.objType == ATDL_OBJ_THREAD) {
                        TerminateThread((HANDLE)target->rec.nativeHandle, 0xDEAD);
                    }
                    target->rec.exitCode = 0xDEAD;
                    target->rec.state    = ATDL_STATE_TIMEOUT;
                    AtdlInternal_SyncSlot(target);
                }
            }

            AtdlInternal_SyncSlot(slot);
        }
    }
    AtdlInternal_Unlock();
    return expiredCount;
}

int Atdl_GetSlotRecord(uint64_t slotId, ATDL_SLOT_RECORD* outRec)
{
    if (!outRec) {
        return 0;
    }

    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    *outRec = slot->rec;
    AtdlInternal_Unlock();
    return 1;
}

int Atdl_GetSlotOutputW(uint64_t slotId, AVIS_WCHAR* outBuf, int maxChars)
{
    if (!outBuf || maxChars <= 0) {
        return 0;
    }

    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (!slot) {
        outBuf[0] = L'\0';
        AtdlInternal_Unlock();
        return 0;
    }

    wcsncpy_s(outBuf, (size_t)maxChars, slot->outputBuf, _TRUNCATE);
    int written = (int)wcslen(outBuf);
    AtdlInternal_Unlock();
    return written;
}

int Atdl_GetActiveCount(void)
{
    int count = 0;
    AtdlInternal_Lock();
    for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
        if (g_atdlSlots[i].inUse && g_atdlSlots[i].rec.state == ATDL_STATE_RUNNING) {
            count++;
        }
    }
    AtdlInternal_Unlock();
    return count;
}

void Atdl_ReleaseSlot(uint64_t slotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (slot) {
        if ((slot->rec.objType == ATDL_OBJ_PROCESS || slot->rec.objType == ATDL_OBJ_THREAD) && slot->rec.nativeHandle) {
            CloseHandle((HANDLE)slot->rec.nativeHandle);
        } else if (slot->rec.objType == ATDL_OBJ_FIBER && slot->rec.nativeHandle && slot->rec.osId == 0) {
            DeleteFiber(slot->rec.nativeHandle);
        }
        AtdlInternal_RemoveSlotFromTracker(slotId);
        slot->inUse = 0;
    }
    AtdlInternal_Unlock();
}
