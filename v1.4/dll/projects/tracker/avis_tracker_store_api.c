#ifndef AVIS_TRACKER_EXPORTS
#define AVIS_TRACKER_EXPORTS
#endif
#include "avis_tracker.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

FG_ENTRY* TrackStore_FindOrCreate(FG_NAMESPACE ns, uint64_t id, size_t allocSize);
int       TrackStore_Delete(FG_NAMESPACE ns, uint64_t id);

// --- Core Namespace Handle Operations ---

AVIS_TRACK_API uint64_t AVIS_CALL _FG_LetEx(FG_NAMESPACE ns, uint64_t id, size_t size) {
    FG_ENTRY* e = TrackStore_FindOrCreate(ns, id, size > 0 ? size : 8);
    return e ? e->key : 0;
}

AVIS_TRACK_API void* AVIS_CALL _FG_GetEx(FG_NAMESPACE ns, uint64_t id) {
    FG_ENTRY* e = TrackStore_FindOrCreate(ns, id, 0);
    return e ? e->data : NULL;
}

AVIS_TRACK_API void AVIS_CALL _FG_SetEx(FG_NAMESPACE ns, uint64_t id, const void* src, size_t size) {
    if (!src || size == 0) return;
    FG_ENTRY* e = TrackStore_FindOrCreate(ns, id, size);
    if (e && e->data) CopyMemory(e->data, src, size);
}

AVIS_TRACK_API int AVIS_CALL _FG_DelEx(FG_NAMESPACE ns, uint64_t id) {
    return TrackStore_Delete(ns, id);
}

AVIS_TRACK_API int AVIS_CALL _FG_ExistsEx(FG_NAMESPACE ns, uint64_t id) {
    return (TrackStore_FindOrCreate(ns, id, 0) != NULL) ? 1 : 0;
}

// --- Legacy FG_NS_USER Shorthands ---

AVIS_TRACK_API FG_Handle AVIS_CALL _FG_Let(FG_Handle hndl, size_t size) {
    return _FG_LetEx(FG_NS_USER, hndl, size);
}

AVIS_TRACK_API void* AVIS_CALL _FG_Get(FG_Handle handle) {
    return _FG_GetEx(FG_NS_USER, handle);
}

AVIS_TRACK_API void AVIS_CALL _FG_Set(FG_Handle handle, const void* src, size_t size) {
    _FG_SetEx(FG_NS_USER, handle, src, size);
}

AVIS_TRACK_API int AVIS_CALL _FG_Del(FG_Handle handle) {
    return _FG_DelEx(FG_NS_USER, handle);
}

// --- GUID & String Identifier Hashing / Binding (FG_NS_ID64) ---

AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_HashGuidA(const char* guidOrName) {
    uint64_t hash = 14695981039346656037ULL;
    if (!guidOrName) return hash;
    for (const char* p = guidOrName; *p; p++) {
        char c = *p;
        if (c == '{' || c == '}' || c == '-') continue;
        if (c >= 'A' && c <= 'Z') c = (char)(c + 32);
        hash ^= (uint64_t)(uint8_t)c;
        hash *= 1099511628211ULL;
    }
    return hash;
}

AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_HashGuidW(const wchar_t* wGuidOrName) {
    uint64_t hash = 14695981039346656037ULL;
    if (!wGuidOrName) return hash;
    for (const wchar_t* p = wGuidOrName; *p; p++) {
        wchar_t c = *p;
        if (c == L'{' || c == L'}' || c == L'-') continue;
        if (c >= L'A' && c <= L'Z') c = (wchar_t)(c + 32);
        hash ^= (uint64_t)(uint16_t)c;
        hash *= 1099511628211ULL;
    }
    return hash;
}

AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_BindGuidA(const char* guidOrName, uint64_t targetHandle) {
    if (!guidOrName || !guidOrName[0]) return 0;
    uint64_t id = AvisTrack_HashGuidA(guidOrName);
    _FG_SetEx(FG_NS_ID64, id, &targetHandle, sizeof(uint64_t));
    return id;
}

AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_ResolveGuidA(const char* guidOrName) {
    if (!guidOrName || !guidOrName[0]) return 0;
    uint64_t id = AvisTrack_HashGuidA(guidOrName);
    uint64_t* pVal = (uint64_t*)_FG_GetEx(FG_NS_ID64, id);
    return pVal ? *pVal : 0;
}

AVIS_TRACK_API int AVIS_CALL AvisTrack_UnbindGuidA(const char* guidOrName) {
    if (!guidOrName || !guidOrName[0]) return 0;
    return _FG_DelEx(FG_NS_ID64, AvisTrack_HashGuidA(guidOrName));
}
