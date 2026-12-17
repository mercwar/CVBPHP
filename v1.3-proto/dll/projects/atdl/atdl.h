#pragma once

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <objbase.h>
#include <stdint.h>

#ifdef __cplusplus
extern "C" {
#endif

#ifndef ATDL_EXPORT
#define ATDL_EXPORT __declspec(dllexport)
#endif

#ifndef AVIS_HANDLE
typedef void* AVIS_HANDLE;
#endif

#ifndef AVIS_WCHAR
typedef wchar_t AVIS_WCHAR;
#endif

/* Apartment Concurrency Models */
#define ATDL_APT_STA  0  /* COINIT_APARTMENTTHREADED */
#define ATDL_APT_MTA  1  /* COINIT_MULTITHREADED */

/* Tracked Object Types */
#define ATDL_OBJ_APARTMENT  1
#define ATDL_OBJ_PROCESS    2
#define ATDL_OBJ_THREAD     3
#define ATDL_OBJ_FIBER      4
#define ATDL_OBJ_TIMER      5

/* Execution States */
#define ATDL_STATE_IDLE       0
#define ATDL_STATE_RUNNING    1
#define ATDL_STATE_COMPLETED  2
#define ATDL_STATE_TIMEOUT    3
#define ATDL_STATE_TERMINATED 4
#define ATDL_STATE_ERROR     -1

/* Tracker Slot Metadata Record (Synced with avis_tracker.dll MW_KERN) */
#pragma pack(push, 8)
typedef struct ATDL_SLOT_RECORD {
    uint64_t slotId;
    uint32_t objType;
    uint32_t state;
    uint32_t osId;          /* PID, TID, or Timer ID */
    uint32_t exitCode;
    uint64_t startTickMs;
    uint64_t timeoutMs;
    AVIS_HANDLE nativeHandle;
} ATDL_SLOT_RECORD;
#pragma pack(pop)

/* -------------------------------------------------------------------------
 * 1. Engine & Apartment Lifecycle (COM STA/MTA + Tracker Linkage)
 * ------------------------------------------------------------------------- */
ATDL_EXPORT int         Atdl_IsReady(void);
ATDL_EXPORT int         Atdl_Init(int apartmentModel);
ATDL_EXPORT void        Atdl_Shutdown(void);
ATDL_EXPORT int         Atdl_EnterApartment(int apartmentModel);
ATDL_EXPORT void        Atdl_LeaveApartment(void);
ATDL_EXPORT uint32_t    Atdl_GetApartmentThreadId(void);
ATDL_EXPORT int         Atdl_PumpMessages(uint32_t maxMilliseconds);

/* -------------------------------------------------------------------------
 * 2. Process Management & Timeout Enforcement
 * ------------------------------------------------------------------------- */
ATDL_EXPORT uint64_t    Atdl_SpawnProcessW(const AVIS_WCHAR* wExePath, const AVIS_WCHAR* wArgs, const AVIS_WCHAR* wWorkDir, uint32_t timeoutMs, int hiddenWindow);
ATDL_EXPORT uint64_t    Atdl_AttachProcess(uint32_t pid, uint32_t timeoutMs);
ATDL_EXPORT int         Atdl_WaitSlot(uint64_t slotId, uint32_t waitMs);
ATDL_EXPORT int         Atdl_TerminateSlot(uint64_t slotId, uint32_t exitCode);
ATDL_EXPORT uint32_t    Atdl_GetProcessId(uint64_t slotId);

/* -------------------------------------------------------------------------
 * 3. Worker Threads & Synchronized Execution
 * ------------------------------------------------------------------------- */
ATDL_EXPORT uint64_t    Atdl_CreateWorkerThreadW(const AVIS_WCHAR* wCommandLine, const AVIS_WCHAR* wWorkDir, int apartmentModel, uint32_t timeoutMs);
ATDL_EXPORT int         Atdl_SuspendThread(uint64_t slotId);
ATDL_EXPORT int         Atdl_ResumeThread(uint64_t slotId);
ATDL_EXPORT uint32_t    Atdl_GetThreadId(uint64_t slotId);

/* -------------------------------------------------------------------------
 * 4. Win32 Fiber Cooperative Scheduling
 * ------------------------------------------------------------------------- */
ATDL_EXPORT uint64_t    Atdl_ConvertThreadToFiber(void);
ATDL_EXPORT int         Atdl_ConvertFiberToThread(void);
ATDL_EXPORT uint64_t    Atdl_CreateFiberW(uint32_t stackSize, const AVIS_WCHAR* wFiberName, const AVIS_WCHAR* wPayload);
ATDL_EXPORT int         Atdl_SwitchToFiber(uint64_t fiberSlotId);
ATDL_EXPORT void        Atdl_DeleteFiber(uint64_t fiberSlotId);
ATDL_EXPORT uint64_t    Atdl_GetCurrentFiberSlot(void);

/* -------------------------------------------------------------------------
 * 5. Timeouts, Watchdogs & Tracker Inspection (MW_KERN)
 * ------------------------------------------------------------------------- */
ATDL_EXPORT uint64_t    Atdl_CreateTimeout(uint32_t timeoutMs, int autoTerminateTargetSlot, uint64_t targetSlotId);
ATDL_EXPORT int         Atdl_ResetTimeout(uint64_t timerSlotId, uint32_t newTimeoutMs);
ATDL_EXPORT int         Atdl_IsTimedOut(uint64_t slotId);
ATDL_EXPORT int         Atdl_SweepTimeouts(void);
ATDL_EXPORT int         Atdl_GetSlotRecord(uint64_t slotId, ATDL_SLOT_RECORD* outRec);
ATDL_EXPORT int         Atdl_GetSlotOutputW(uint64_t slotId, AVIS_WCHAR* outBuf, int maxChars);
ATDL_EXPORT int         Atdl_GetActiveCount(void);
ATDL_EXPORT void        Atdl_ReleaseSlot(uint64_t slotId);

#ifdef __cplusplus
}
#endif

