#include "atdl_internal.h"
#include <wchar.h>

typedef void* FG_NAMESPACE_PTR;
typedef uint64_t (__cdecl *PFN_FG_LetEx)(FG_NAMESPACE_PTR ns, uint64_t id, size_t size);
typedef void     (__cdecl *PFN_FG_SetEx)(FG_NAMESPACE_PTR ns, uint64_t id, void* src, size_t size);
typedef int      (__cdecl *PFN_FG_DelEx)(FG_NAMESPACE_PTR ns, uint64_t id);

static HMODULE          g_hTrackerMod = NULL;
static FG_NAMESPACE_PTR g_pMwKern     = NULL;
static PFN_FG_LetEx     g_pfnLetEx    = NULL;
static PFN_FG_SetEx     g_pfnSetEx    = NULL;
static PFN_FG_DelEx     g_pfnDelEx    = NULL;
static uint64_t         g_nextSlotId  = 1;

CRITICAL_SECTION   g_atdlCs;
int                g_atdlInitialized = 0;
ATDL_INTERNAL_SLOT g_atdlSlots[ATDL_MAX_SLOTS];
DWORD              g_atdlTlsFiberSlot = TLS_OUT_OF_INDEXES;

BOOL WINAPI DllMain(HINSTANCE hInst, DWORD reason, LPVOID reserved)
{
    (void)hInst;
    (void)reserved;

    if (reason == DLL_PROCESS_ATTACH) {
        InitializeCriticalSection(&g_atdlCs);
        g_atdlTlsFiberSlot = TlsAlloc();
        ZeroMemory(g_atdlSlots, sizeof(g_atdlSlots));
    } else if (reason == DLL_PROCESS_DETACH) {
        if (g_atdlTlsFiberSlot != TLS_OUT_OF_INDEXES) {
            TlsFree(g_atdlTlsFiberSlot);
            g_atdlTlsFiberSlot = TLS_OUT_OF_INDEXES;
        }
        DeleteCriticalSection(&g_atdlCs);
    }
    return TRUE;
}

void AtdlInternal_Lock(void)
{
    EnterCriticalSection(&g_atdlCs);
}

void AtdlInternal_Unlock(void)
{
    LeaveCriticalSection(&g_atdlCs);
}

void AtdlInternal_BindTracker(void)
{
    if (g_hTrackerMod != NULL) {
        return;
    }

    g_hTrackerMod = GetModuleHandleW(L"avis_tracker.dll");
    if (!g_hTrackerMod) {
        g_hTrackerMod = LoadLibraryW(L"avis_tracker.dll");
    }

    if (g_hTrackerMod) {
        FG_NAMESPACE_PTR* ppKern = (FG_NAMESPACE_PTR*)GetProcAddress(g_hTrackerMod, "MW_KERN");
        if (ppKern) {
            g_pMwKern = *ppKern;
        }
        g_pfnLetEx = (PFN_FG_LetEx)GetProcAddress(g_hTrackerMod, "_FG_LetEx");
        g_pfnSetEx = (PFN_FG_SetEx)GetProcAddress(g_hTrackerMod, "_FG_SetEx");
        g_pfnDelEx = (PFN_FG_DelEx)GetProcAddress(g_hTrackerMod, "_FG_DelEx");
    }
}

void AtdlInternal_SyncSlot(ATDL_INTERNAL_SLOT* slot)
{
    if (!slot || !g_pMwKern || !g_pfnLetEx || !g_pfnSetEx) {
        return;
    }

    uint64_t trackerKey = 0x41540000ULL | (slot->rec.slotId & 0xFFFFULL);
    g_pfnLetEx(g_pMwKern, trackerKey, sizeof(ATDL_SLOT_RECORD));
    g_pfnSetEx(g_pMwKern, trackerKey, &slot->rec, sizeof(ATDL_SLOT_RECORD));
}

void AtdlInternal_RemoveSlotFromTracker(uint64_t slotId)
{
    if (!g_pMwKern || !g_pfnDelEx) {
        return;
    }

    uint64_t trackerKey = 0x41540000ULL | (slotId & 0xFFFFULL);
    g_pfnDelEx(g_pMwKern, trackerKey);
}

ATDL_INTERNAL_SLOT* AtdlInternal_AllocSlot(uint32_t objType, uint32_t timeoutMs)
{
    for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
        if (!g_atdlSlots[i].inUse) {
            ZeroMemory(&g_atdlSlots[i], sizeof(ATDL_INTERNAL_SLOT));
            g_atdlSlots[i].inUse           = 1;
            g_atdlSlots[i].rec.slotId      = g_nextSlotId++;
            g_atdlSlots[i].rec.objType     = objType;
            g_atdlSlots[i].rec.state       = ATDL_STATE_IDLE;
            g_atdlSlots[i].rec.startTickMs = GetTickCount64();
            g_atdlSlots[i].rec.timeoutMs   = timeoutMs;
            return &g_atdlSlots[i];
        }
    }
    return NULL;
}

ATDL_INTERNAL_SLOT* AtdlInternal_FindSlot(uint64_t slotId)
{
    if (slotId == 0) {
        return NULL;
    }
    for (int i = 0; i < ATDL_MAX_SLOTS; ++i) {
        if (g_atdlSlots[i].inUse && g_atdlSlots[i].rec.slotId == slotId) {
            return &g_atdlSlots[i];
        }
    }
    return NULL;
}

void AtdlInternal_CapturePipe(HANDLE hReadPipe, ATDL_INTERNAL_SLOT* slot)
{
    char chunk[1024];
    DWORD bytesRead = 0;
    size_t wOffset = wcslen(slot->outputBuf);

    while (ReadFile(hReadPipe, chunk, sizeof(chunk) - 1, &bytesRead, NULL) && bytesRead > 0) {
        chunk[bytesRead] = '\0';
        int remaining = (int)(ATDL_MAX_OUT - 1 - wOffset);
        if (remaining <= 0) {
            break;
        }
        int converted = MultiByteToWideChar(CP_UTF8, 0, chunk, (int)bytesRead, slot->outputBuf + wOffset, remaining);
        if (converted > 0) {
            wOffset += (size_t)converted;
            slot->outputBuf[wOffset] = L'\0';
        }
    }
}
