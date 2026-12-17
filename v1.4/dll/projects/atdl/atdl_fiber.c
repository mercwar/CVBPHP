#include "atdl_internal.h"
#include <wchar.h>
#include <stdio.h>

static VOID WINAPI AtdlFiberProc(LPVOID lpParam)
{
    uint64_t slotId = (uint64_t)(uintptr_t)lpParam;
    LPVOID primaryFiber = NULL;

    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(slotId);
    if (slot) {
        slot->rec.state = ATDL_STATE_RUNNING;
        _snwprintf_s(
            slot->outputBuf,
            ATDL_MAX_OUT,
            _TRUNCATE,
            L"Fiber[%s] executed payload: %s",
            slot->name,
            slot->cmdLine
        );
        slot->rec.state = ATDL_STATE_COMPLETED;
        AtdlInternal_SyncSlot(slot);

        for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
            if (g_atdlSlots[i].inUse && g_atdlSlots[i].rec.objType == ATDL_OBJ_FIBER && g_atdlSlots[i].rec.osId == 1) {
                primaryFiber = g_atdlSlots[i].rec.nativeHandle;
                if (g_atdlTlsFiberSlot != TLS_OUT_OF_INDEXES) {
                    TlsSetValue(g_atdlTlsFiberSlot, (LPVOID)(uintptr_t)g_atdlSlots[i].rec.slotId);
                }
                break;
            }
        }
    }
    AtdlInternal_Unlock();

    if (primaryFiber) {
        SwitchToFiber(primaryFiber);
    }
}

uint64_t Atdl_ConvertThreadToFiber(void)
{
    LPVOID pFiber = ConvertThreadToFiber(NULL);
    if (!pFiber && GetLastError() == ERROR_ALREADY_FIBER) {
        pFiber = GetCurrentFiber();
    }
    if (!pFiber) {
        return 0;
    }

    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_FIBER, 0);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    slot->rec.nativeHandle = (AVIS_HANDLE)pFiber;
    slot->rec.osId         = 1;
    slot->rec.state        = ATDL_STATE_RUNNING;
    wcsncpy_s(slot->name, 128, L"PrimaryFiber", _TRUNCATE);

    uint64_t slotId = slot->rec.slotId;
    if (g_atdlTlsFiberSlot != TLS_OUT_OF_INDEXES) {
        TlsSetValue(g_atdlTlsFiberSlot, (LPVOID)(uintptr_t)slotId);
    }
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return slotId;
}

int Atdl_ConvertFiberToThread(void)
{
    if (g_atdlTlsFiberSlot != TLS_OUT_OF_INDEXES) {
        TlsSetValue(g_atdlTlsFiberSlot, NULL);
    }
    return ConvertFiberToThread() ? 1 : 0;
}

uint64_t Atdl_CreateFiberW(uint32_t stackSize, const AVIS_WCHAR* wFiberName, const AVIS_WCHAR* wPayload)
{
    AtdlInternal_Lock();
    AtdlInternal_BindTracker();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_AllocSlot(ATDL_OBJ_FIBER, 0);
    if (!slot) {
        AtdlInternal_Unlock();
        return 0;
    }

    if (wFiberName && wFiberName[0]) {
        wcsncpy_s(slot->name, 128, wFiberName, _TRUNCATE);
    }
    if (wPayload && wPayload[0]) {
        wcsncpy_s(slot->cmdLine, ATDL_MAX_CMD, wPayload, _TRUNCATE);
    }

    uint64_t slotId = slot->rec.slotId;
    LPVOID pFiber = CreateFiber((SIZE_T)stackSize, AtdlFiberProc, (LPVOID)(uintptr_t)slotId);
    if (!pFiber) {
        slot->inUse = 0;
        AtdlInternal_Unlock();
        return 0;
    }

    slot->rec.nativeHandle = (AVIS_HANDLE)pFiber;
    slot->rec.osId         = 0;
    slot->rec.state        = ATDL_STATE_IDLE;
    AtdlInternal_SyncSlot(slot);
    AtdlInternal_Unlock();
    return slotId;
}

int Atdl_SwitchToFiber(uint64_t fiberSlotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(fiberSlotId);
    if (!slot || slot->rec.objType != ATDL_OBJ_FIBER || !slot->rec.nativeHandle) {
        AtdlInternal_Unlock();
        return 0;
    }

    LPVOID targetFiber = slot->rec.nativeHandle;
    if (g_atdlTlsFiberSlot != TLS_OUT_OF_INDEXES) {
        TlsSetValue(g_atdlTlsFiberSlot, (LPVOID)(uintptr_t)fiberSlotId);
    }
    AtdlInternal_Unlock();

    SwitchToFiber(targetFiber);
    return 1;
}

void Atdl_DeleteFiber(uint64_t fiberSlotId)
{
    AtdlInternal_Lock();
    ATDL_INTERNAL_SLOT* slot = AtdlInternal_FindSlot(fiberSlotId);
    if (slot && slot->rec.objType == ATDL_OBJ_FIBER) {
        if (slot->rec.nativeHandle && slot->rec.osId == 0) {
            DeleteFiber(slot->rec.nativeHandle);
        }
        AtdlInternal_RemoveSlotFromTracker(fiberSlotId);
        slot->inUse = 0;
    }
    AtdlInternal_Unlock();
}

uint64_t Atdl_GetCurrentFiberSlot(void)
{
    if (g_atdlTlsFiberSlot == TLS_OUT_OF_INDEXES) {
        return 0;
    }
    return (uint64_t)(uintptr_t)TlsGetValue(g_atdlTlsFiberSlot);
}
