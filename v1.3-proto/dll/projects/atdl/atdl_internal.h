#pragma once

#include "atdl.h"

#define ATDL_MAX_SLOTS 256
#define ATDL_MAX_CMD   2048
#define ATDL_MAX_OUT   16384

typedef struct ATDL_INTERNAL_SLOT {
    int              inUse;
    ATDL_SLOT_RECORD rec;
    int              aptModel;
    int              autoTerminateTarget;
    uint64_t         targetSlotId;
    WCHAR            name[128];
    WCHAR            cmdLine[ATDL_MAX_CMD];
    WCHAR            workDir[MAX_PATH];
    WCHAR            outputBuf[ATDL_MAX_OUT];
} ATDL_INTERNAL_SLOT;

extern CRITICAL_SECTION   g_atdlCs;
extern int                g_atdlInitialized;
extern ATDL_INTERNAL_SLOT g_atdlSlots[ATDL_MAX_SLOTS];
extern DWORD              g_atdlTlsFiberSlot;

void                AtdlInternal_Lock(void);
void                AtdlInternal_Unlock(void);
void                AtdlInternal_BindTracker(void);
void                AtdlInternal_SyncSlot(ATDL_INTERNAL_SLOT* slot);
void                AtdlInternal_RemoveSlotFromTracker(uint64_t slotId);
ATDL_INTERNAL_SLOT* AtdlInternal_AllocSlot(uint32_t objType, uint32_t timeoutMs);
ATDL_INTERNAL_SLOT* AtdlInternal_FindSlot(uint64_t slotId);
void                AtdlInternal_CapturePipe(HANDLE hReadPipe, ATDL_INTERNAL_SLOT* slot);
