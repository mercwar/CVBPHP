#ifndef AVIS_TRACKER_EXPORTS
#define AVIS_TRACKER_EXPORTS
#endif
#include "avis_tracker.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

AVIS_TRACK_API FG_ENTRY*** MW_WINS = NULL;
AVIS_TRACK_API FG_ENTRY*** MW_GDI  = NULL;
AVIS_TRACK_API FG_ENTRY*** MW_KERN = NULL;
AVIS_TRACK_API FG_ENTRY*** MW_MODS = NULL;
AVIS_TRACK_API FG_ENTRY*** MW_REG  = NULL;
AVIS_TRACK_API FG_ENTRY*** MW_IDS  = NULL;

static FG_ENTRY*** g_matrices[FG_NS_COUNT] = { NULL };
static int         g_engineRefs            = 0;

static void* TrackAlloc(size_t bytes) {
    return HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, bytes);
}

static void TrackFree(void* ptr) {
    if (ptr) HeapFree(GetProcessHeap(), 0, ptr);
}

static void BucketIndex(uint64_t id, uint32_t* outRow, uint32_t* outCol) {
    uint64_t h = id ^ (id >> 16) ^ (id >> 32);
    *outRow = (uint32_t)((h >> 8) & 0xFF);
    *outCol = (uint32_t)(h & 0xFF);
}

static FG_ENTRY*** AllocMatrix256(void) {
    FG_ENTRY*** rows = (FG_ENTRY***)TrackAlloc(256 * sizeof(FG_ENTRY**));
    if (!rows) return NULL;
    for (int r = 0; r < 256; r++) {
        rows[r] = (FG_ENTRY**)TrackAlloc(256 * sizeof(FG_ENTRY*));
        if (!rows[r]) return NULL;
    }
    return rows;
}

static void ClearMatrix256(FG_ENTRY*** rows) {
    if (!rows) return;
    for (int r = 0; r < 256; r++) {
        if (!rows[r]) continue;
        for (int c = 0; c < 256; c++) {
            FG_ENTRY* cur = rows[r][c];
            while (cur) {
                FG_ENTRY* nxt = cur->next;
                if (cur->data) TrackFree(cur->data);
                TrackFree(cur);
                cur = nxt;
            }
            rows[r][c] = NULL;
        }
    }
}

static void FreeMatrix256(FG_ENTRY*** rows) {
    if (!rows) return;
    ClearMatrix256(rows);
    for (int r = 0; r < 256; r++) {
        if (rows[r]) TrackFree(rows[r]);
    }
    TrackFree(rows);
}

AVIS_TRACK_API int AVIS_CALL AvisTrack_IsReady(void) {
    return (g_engineRefs > 0 && g_matrices[FG_NS_USER] != NULL) ? 1 : 0;
}

AVIS_TRACK_API int AVIS_CALL InitTrackerEngine(void) {
    if (g_engineRefs > 0) {
        g_engineRefs++;
        return 1;
    }

    for (int ns = 0; ns < FG_NS_COUNT; ns++) {
        g_matrices[ns] = AllocMatrix256();
        if (!g_matrices[ns]) return 0;
    }

    MW_WINS = g_matrices[FG_NS_USER];
    MW_GDI  = g_matrices[FG_NS_GDI];
    MW_KERN = g_matrices[FG_NS_KERNEL];
    MW_MODS = g_matrices[FG_NS_MODULE];
    MW_REG  = g_matrices[FG_NS_REG];
    MW_IDS  = g_matrices[FG_NS_ID64];

    g_engineRefs = 1;
    return 1;
}

AVIS_TRACK_API void AVIS_CALL ShutdownTrackerEngine(void) {
    if (g_engineRefs <= 0) return;
    g_engineRefs--;
    if (g_engineRefs > 0) return;

    for (int ns = 0; ns < FG_NS_COUNT; ns++) {
        FreeMatrix256(g_matrices[ns]);
        g_matrices[ns] = NULL;
    }
    MW_WINS = MW_GDI = MW_KERN = MW_MODS = MW_REG = MW_IDS = NULL;
}

AVIS_TRACK_API void AVIS_CALL AvisTrack_ClearNamespace(FG_NAMESPACE ns) {
    if (ns < 0 || ns >= FG_NS_COUNT || !g_matrices[ns]) return;
    ClearMatrix256(g_matrices[ns]);
}

AVIS_TRACK_API uint32_t AVIS_CALL AvisTrack_CountNamespace(FG_NAMESPACE ns) {
    if (ns < 0 || ns >= FG_NS_COUNT || !g_matrices[ns]) return 0;
    uint32_t count = 0;
    for (int r = 0; r < 256; r++) {
        for (int c = 0; c < 256; c++) {
            for (FG_ENTRY* cur = g_matrices[ns][r][c]; cur; cur = cur->next) {
                count++;
            }
        }
    }
    return count;
}

FG_ENTRY* TrackStore_FindOrCreate(FG_NAMESPACE ns, uint64_t id, size_t allocSize) {
    if (ns < 0 || ns >= FG_NS_COUNT) return NULL;
    if (!g_matrices[ns] && !InitTrackerEngine()) return NULL;

    uint32_t r = 0, c = 0;
    BucketIndex(id, &r, &c);

    FG_ENTRY* cur = g_matrices[ns][r][c];
    while (cur) {
        if (cur->key == id) {
            if (allocSize > 0 && cur->size != allocSize) {
                if (cur->data) TrackFree(cur->data);
                cur->data = TrackAlloc(allocSize);
                cur->size = allocSize;
            }
            return cur;
        }
        cur = cur->next;
    }

    if (allocSize == 0) return NULL;

    FG_ENTRY* node = (FG_ENTRY*)TrackAlloc(sizeof(FG_ENTRY));
    if (!node) return NULL;
    node->key  = id;
    node->size = allocSize;
    node->data = TrackAlloc(allocSize);
    node->next = g_matrices[ns][r][c];
    g_matrices[ns][r][c] = node;
    return node;
}

int TrackStore_Delete(FG_NAMESPACE ns, uint64_t id) {
    if (ns < 0 || ns >= FG_NS_COUNT || !g_matrices[ns]) return 0;
    uint32_t r = 0, c = 0;
    BucketIndex(id, &r, &c);

    FG_ENTRY* prev = NULL;
    FG_ENTRY* cur = g_matrices[ns][r][c];
    while (cur) {
        if (cur->key == id) {
            if (prev) prev->next = cur->next;
            else g_matrices[ns][r][c] = cur->next;
            if (cur->data) TrackFree(cur->data);
            TrackFree(cur);
            return 1;
        }
        prev = cur;
        cur = cur->next;
    }
    return 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
        InitTrackerEngine();
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        if (g_engineRefs > 0) {
            g_engineRefs = 1;
            ShutdownTrackerEngine();
        }
    }
    return TRUE;
}
