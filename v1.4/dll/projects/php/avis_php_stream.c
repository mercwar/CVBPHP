#ifndef AVIS_PHP_EXPORTS
#define AVIS_PHP_EXPORTS
#endif

#include "avis_php.h"

static SRWLOCK  g_streamLock = SRWLOCK_INIT;
static char*    g_streamBuf  = NULL;
static uint32_t g_streamLen  = 0;
static uint32_t g_streamCap  = 0;

static uint8_t* g_cdataBuf   = NULL;
static uint32_t g_cdataLen   = 0;
static uint32_t g_cdataCap   = 0;

typedef void (AVIS_CALL *PFN_TrackSetEx)(FG_NAMESPACE ns, uint64_t id, void* src, size_t size);
typedef int  (AVIS_CALL *PFN_FioWriteAllUtf8W)(const AVIS_WCHAR* wFilePath, const char* utf8Data, uint32_t byteLen);

static int EnsureStreamCapacityLocked(uint32_t requiredBytes) {
    if (requiredBytes <= g_streamCap && g_streamBuf != NULL) return 1;
    if (requiredBytes > AVIS_PHP_MAX_STREAM_CAP) return 0;

    uint32_t newCap = (g_streamCap == 0) ? AVIS_PHP_INITIAL_STREAM_CAP : g_streamCap;
    while (newCap < requiredBytes) {
        if (newCap >= AVIS_PHP_MAX_STREAM_CAP / 2u) {
            newCap = AVIS_PHP_MAX_STREAM_CAP;
            break;
        }
        newCap *= 2u;
    }

    HANDLE hHeap = GetProcessHeap();
    char* newBuf = g_streamBuf
        ? (char*)HeapReAlloc(hHeap, HEAP_ZERO_MEMORY, g_streamBuf, (SIZE_T)newCap)
        : (char*)HeapAlloc(hHeap, HEAP_ZERO_MEMORY, (SIZE_T)newCap);

    if (!newBuf) return 0;
    g_streamBuf = newBuf;
    g_streamCap = newCap;

    AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
    if (st) st->streamCapacity = g_streamCap;
    return 1;
}

void AvisPhp_StreamInit(void) {
    AcquireSRWLockExclusive(&g_streamLock);
    EnsureStreamCapacityLocked(AVIS_PHP_INITIAL_STREAM_CAP);
    if (g_streamBuf) g_streamBuf[0] = '\0';
    g_streamLen = 0;
    ReleaseSRWLockExclusive(&g_streamLock);
}

void AvisPhp_StreamFreeAll(void) {
    AcquireSRWLockExclusive(&g_streamLock);
    HANDLE hHeap = GetProcessHeap();
    if (g_streamBuf) {
        HeapFree(hHeap, 0, g_streamBuf);
        g_streamBuf = NULL;
    }
    if (g_cdataBuf) {
        HeapFree(hHeap, 0, g_cdataBuf);
        g_cdataBuf = NULL;
    }
    g_streamLen = 0;
    g_streamCap = 0;
    g_cdataLen  = 0;
    g_cdataCap  = 0;
    ReleaseSRWLockExclusive(&g_streamLock);
}

void AvisPhp_StreamAppendUtf8(const char* str, size_t len) {
    if (!str || len == 0) return;

    AcquireSRWLockExclusive(&g_streamLock);
    uint32_t addLen = (len > (size_t)AVIS_PHP_MAX_STREAM_CAP) ? AVIS_PHP_MAX_STREAM_CAP : (uint32_t)len;
    if (g_streamLen + addLen + 1u > AVIS_PHP_MAX_STREAM_CAP) {
        if (g_streamLen + 1u >= AVIS_PHP_MAX_STREAM_CAP) {
            ReleaseSRWLockExclusive(&g_streamLock);
            return;
        }
        addLen = (AVIS_PHP_MAX_STREAM_CAP - 1u) - g_streamLen;
    }

    if (EnsureStreamCapacityLocked(g_streamLen + addLen + 1u)) {
        CopyMemory(g_streamBuf + g_streamLen, str, (SIZE_T)addLen);
        g_streamLen += addLen;
        g_streamBuf[g_streamLen] = '\0';

        AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
        if (st) st->streamWritePos = g_streamLen;
    }
    ReleaseSRWLockExclusive(&g_streamLock);
}

const char* AvisPhp_StreamGetRawUtf8(uint32_t* outLen) {
    AcquireSRWLockShared(&g_streamLock);
    if (outLen) *outLen = g_streamLen;
    const char* ptr = g_streamBuf ? g_streamBuf : "";
    ReleaseSRWLockShared(&g_streamLock);
    return ptr;
}

void AvisPhp_SyncSessionToTracker(void) {
    AVIS_HANDLE hTrack = AvisPhp_GetModuleHandle(L"avis_tracker.dll");
    if (!hTrack) return;

    PFN_TrackSetEx fnSetEx = (PFN_TrackSetEx)GetProcAddress((HMODULE)hTrack, "_FG_SetEx");
    AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
    if (fnSetEx && st) {
        fnSetEx(FG_NS_ID64, AVIS_PHP_INSTANCE_KEY, st, sizeof(AVIS_PHP_INSTANCE));
    }
}

AVIS_PHP_API void AVIS_CALL AvisPhp_StreamClear(void) {
    AcquireSRWLockExclusive(&g_streamLock);
    g_streamLen = 0;
    if (g_streamBuf) g_streamBuf[0] = '\0';
    AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
    if (st) st->streamWritePos = 0;
    ReleaseSRWLockExclusive(&g_streamLock);
}

AVIS_PHP_API uint32_t AVIS_CALL AvisPhp_StreamReadW(AVIS_WCHAR* outWideBuf, int maxChars) {
    AcquireSRWLockShared(&g_streamLock);
    uint32_t curLen = g_streamLen;
    if (!outWideBuf || maxChars <= 0) {
        ReleaseSRWLockShared(&g_streamLock);
        return curLen;
    }
    if (curLen == 0 || !g_streamBuf) {
        outWideBuf[0] = L'\0';
        ReleaseSRWLockShared(&g_streamLock);
        return 0;
    }
    int n = AvisPhp_Utf8ToWide(g_streamBuf, outWideBuf, maxChars);
    ReleaseSRWLockShared(&g_streamLock);
    return (n > 0) ? (uint32_t)(n - 1) : 0;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_StreamFlushToFileW(const AVIS_WCHAR* wOutFilePath) {
    if (!wOutFilePath || !wOutFilePath[0]) return 0;

    AVIS_HANDLE hFio = AvisPhp_GetModuleHandle(L"avis_fio.dll");
    if (!hFio) return 0;

    PFN_FioWriteAllUtf8W fnWrite = (PFN_FioWriteAllUtf8W)GetProcAddress((HMODULE)hFio, "AvisFio_WriteAllUtf8W");
    if (!fnWrite) return 0;

    AcquireSRWLockShared(&g_streamLock);
    int res = fnWrite(wOutFilePath, g_streamBuf ? g_streamBuf : "", g_streamLen);
    ReleaseSRWLockShared(&g_streamLock);
    return res;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_StreamPushToHwnd(AVIS_HANDLE targetHwnd) {
    if (!targetHwnd || !IsWindow((HWND)targetHwnd)) return 0;

    AcquireSRWLockShared(&g_streamLock);
    uint32_t snapLen = g_streamLen;
    if (snapLen == 0 || !g_streamBuf) {
        ReleaseSRWLockShared(&g_streamLock);
        SendMessageW((HWND)targetHwnd, WM_SETTEXT, 0, (LPARAM)L"");
        return 0;
    }

    if (snapLen > UINT32_MAX - 8u) {
        ReleaseSRWLockShared(&g_streamLock);
        return 0;
    }

    int maxChars = (int)(snapLen + 4u);
    HANDLE hHeap = GetProcessHeap();
    AVIS_WCHAR* wideTmp = (AVIS_WCHAR*)HeapAlloc(hHeap, HEAP_ZERO_MEMORY, (SIZE_T)maxChars * sizeof(AVIS_WCHAR));
    if (!wideTmp) {
        ReleaseSRWLockShared(&g_streamLock);
        return 0;
    }

    AvisPhp_Utf8ToWide(g_streamBuf, wideTmp, maxChars);
    ReleaseSRWLockShared(&g_streamLock);

    SendMessageW((HWND)targetHwnd, WM_SETTEXT, 0, (LPARAM)wideTmp);
    HeapFree(hHeap, 0, wideTmp);

    AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
    if (st) st->targetHwnd = (uint64_t)(uintptr_t)targetHwnd;
    return (int)snapLen;
}

AVIS_PHP_API int AVIS_CALL AvisPhp_SetCData(const void* pData, uint32_t byteSize) {
    AcquireSRWLockExclusive(&g_streamLock);
    if (!pData || byteSize == 0) {
        g_cdataLen = 0;
        AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
        if (st) st->cdataPayloadSize = 0;
        ReleaseSRWLockExclusive(&g_streamLock);
        AvisPhp_SyncSessionToTracker();
        return 1;
    }

    if (byteSize > AVIS_PHP_MAX_STREAM_CAP) byteSize = AVIS_PHP_MAX_STREAM_CAP;

    if (byteSize > g_cdataCap || !g_cdataBuf) {
        HANDLE hHeap = GetProcessHeap();
        uint8_t* newBuf = g_cdataBuf
            ? (uint8_t*)HeapReAlloc(hHeap, HEAP_ZERO_MEMORY, g_cdataBuf, (SIZE_T)byteSize)
            : (uint8_t*)HeapAlloc(hHeap, HEAP_ZERO_MEMORY, (SIZE_T)byteSize);
        if (!newBuf) {
            ReleaseSRWLockExclusive(&g_streamLock);
            return 0;
        }
        g_cdataBuf = newBuf;
        g_cdataCap = byteSize;
    }

    CopyMemory(g_cdataBuf, pData, (SIZE_T)byteSize);
    g_cdataLen = byteSize;

    AVIS_PHP_INSTANCE* st = AvisPhp_GetState();
    if (st) st->cdataPayloadSize = g_cdataLen;
    ReleaseSRWLockExclusive(&g_streamLock);

    AvisPhp_SyncSessionToTracker();
    return 1;
}

AVIS_PHP_API uint32_t AVIS_CALL AvisPhp_GetCData(void* outBuf, uint32_t maxBytes) {
    AcquireSRWLockShared(&g_streamLock);
    uint32_t curLen = g_cdataLen;
    if (!outBuf || maxBytes == 0 || !g_cdataBuf) {
        ReleaseSRWLockShared(&g_streamLock);
        return curLen;
    }
    uint32_t toCopy = (curLen < maxBytes) ? curLen : maxBytes;
    CopyMemory(outBuf, g_cdataBuf, (SIZE_T)toCopy);
    ReleaseSRWLockShared(&g_streamLock);
    return toCopy;
}