#include "atdl_internal.h"

int Atdl_IsReady(void)
{
    return 1;
}

int Atdl_Init(int apartmentModel)
{
    AtdlInternal_Lock();
    AtdlInternal_BindTracker();

    DWORD coInit = (apartmentModel == ATDL_APT_MTA) ? COINIT_MULTITHREADED : COINIT_APARTMENTTHREADED;
    HRESULT hr = CoInitializeEx(NULL, coInit);

    if (SUCCEEDED(hr) || hr == RPC_E_CHANGED_MODE) {
        g_atdlInitialized = 1;
        ATDL_INTERNAL_SLOT* aptSlot = AtdlInternal_AllocSlot(ATDL_OBJ_APARTMENT, 0);
        if (aptSlot) {
            aptSlot->aptModel  = apartmentModel;
            aptSlot->rec.state = ATDL_STATE_RUNNING;
            aptSlot->rec.osId  = GetCurrentThreadId();
            AtdlInternal_SyncSlot(aptSlot);
        }
        AtdlInternal_Unlock();
        return 1;
    }

    AtdlInternal_Unlock();
    return 0;
}

void Atdl_Shutdown(void)
{
    AtdlInternal_Lock();
    for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
        if (g_atdlSlots[i].inUse) {
            if (g_atdlSlots[i].rec.objType == ATDL_OBJ_PROCESS || g_atdlSlots[i].rec.objType == ATDL_OBJ_THREAD) {
                if (g_atdlSlots[i].rec.nativeHandle) {
                    CloseHandle((HANDLE)g_atdlSlots[i].rec.nativeHandle);
                }
            } else if (g_atdlSlots[i].rec.objType == ATDL_OBJ_FIBER && g_atdlSlots[i].rec.nativeHandle && g_atdlSlots[i].rec.osId == 0) {
                DeleteFiber(g_atdlSlots[i].rec.nativeHandle);
            }
            AtdlInternal_RemoveSlotFromTracker(g_atdlSlots[i].rec.slotId);
            g_atdlSlots[i].inUse = 0;
        }
    }
    if (g_atdlInitialized) {
        CoUninitialize();
        g_atdlInitialized = 0;
    }
    AtdlInternal_Unlock();
}

int Atdl_EnterApartment(int apartmentModel)
{
    DWORD coInit = (apartmentModel == ATDL_APT_MTA) ? COINIT_MULTITHREADED : COINIT_APARTMENTTHREADED;
    HRESULT hr = CoInitializeEx(NULL, coInit);
    return (SUCCEEDED(hr) || hr == RPC_E_CHANGED_MODE) ? 1 : 0;
}

void Atdl_LeaveApartment(void)
{
    CoUninitialize();
}

uint32_t Atdl_GetApartmentThreadId(void)
{
    return (uint32_t)GetCurrentThreadId();
}

int Atdl_PumpMessages(uint32_t maxMilliseconds)
{
    ULONGLONG start = GetTickCount64();
    MSG msg;
    int pumped = 0;

    while (1) {
        while (PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) {
            if (msg.message == WM_QUIT) {
                return -1;
            }
            TranslateMessage(&msg);
            DispatchMessageW(&msg);
            pumped++;
        }

        if (maxMilliseconds == 0 || (GetTickCount64() - start) >= maxMilliseconds) {
            break;
        }
        MsgWaitForMultipleObjects(0, NULL, FALSE, 5, QS_ALLINPUT);
    }

    return pumped;
}
