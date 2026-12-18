#ifndef AVIS_TRACKER_H
#define AVIS_TRACKER_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_TRACKER_EXPORTS)
  #define AVIS_TRACK_API __declspec(dllexport)
#else
  #define AVIS_TRACK_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

typedef uint64_t FG_Handle;

typedef enum _FG_NAMESPACE {
    FG_NS_USER   = 0,   // HWNDs, Controls, Windows
    FG_NS_GDI    = 1,   // HBRUSH, HPEN, HFONT, HBITMAP
    FG_NS_KERNEL = 2,   // File/Process/Event HANDLEs
    FG_NS_MODULE = 3,   // HMODULE / DLL Handles
    FG_NS_REG    = 4,   // HKEY Registry Handles
    FG_NS_ID64   = 5,   // 64-bit GUIDs & Hashed String Identifiers
    FG_NS_COUNT  = 6
} FG_NAMESPACE;

typedef struct _FG_ENTRY {
    uint64_t          key;
    size_t            size;
    void*             data;
    struct _FG_ENTRY* next;
} FG_ENTRY;

#ifdef __cplusplus
extern "C" {
#endif

// Global Namespace Matrix Pointers
AVIS_TRACK_API extern FG_ENTRY*** MW_WINS;
AVIS_TRACK_API extern FG_ENTRY*** MW_GDI;
AVIS_TRACK_API extern FG_ENTRY*** MW_KERN;
AVIS_TRACK_API extern FG_ENTRY*** MW_MODS;
AVIS_TRACK_API extern FG_ENTRY*** MW_REG;
AVIS_TRACK_API extern FG_ENTRY*** MW_IDS;

// Engine Lifecycle
AVIS_TRACK_API int      AVIS_CALL InitTrackerEngine(void);
AVIS_TRACK_API void     AVIS_CALL ShutdownTrackerEngine(void);
AVIS_TRACK_API int      AVIS_CALL AvisTrack_IsReady(void);
AVIS_TRACK_API void     AVIS_CALL AvisTrack_ClearNamespace(FG_NAMESPACE ns);
AVIS_TRACK_API uint32_t AVIS_CALL AvisTrack_CountNamespace(FG_NAMESPACE ns);

// Core Namespace Handle & Payload Tracking
AVIS_TRACK_API uint64_t AVIS_CALL _FG_LetEx(FG_NAMESPACE ns, uint64_t id, size_t size);
AVIS_TRACK_API void*    AVIS_CALL _FG_GetEx(FG_NAMESPACE ns, uint64_t id);
AVIS_TRACK_API void     AVIS_CALL _FG_SetEx(FG_NAMESPACE ns, uint64_t id, const void* src, size_t size);
AVIS_TRACK_API int      AVIS_CALL _FG_DelEx(FG_NAMESPACE ns, uint64_t id);
AVIS_TRACK_API int      AVIS_CALL _FG_ExistsEx(FG_NAMESPACE ns, uint64_t id);

// Legacy FG_NS_USER Shorthands
AVIS_TRACK_API FG_Handle AVIS_CALL _FG_Let(FG_Handle hndl, size_t size);
AVIS_TRACK_API void*     AVIS_CALL _FG_Get(FG_Handle handle);
AVIS_TRACK_API void      AVIS_CALL _FG_Set(FG_Handle handle, const void* src, size_t size);
AVIS_TRACK_API int       AVIS_CALL _FG_Del(FG_Handle handle);

// GUID & String Identifier Binding (Maps GUID/Name -> 64-bit Handle/ID)
AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_HashGuidA(const char* guidOrName);
AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_HashGuidW(const wchar_t* wGuidOrName);
AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_BindGuidA(const char* guidOrName, uint64_t targetHandle);
AVIS_TRACK_API uint64_t AVIS_CALL AvisTrack_ResolveGuidA(const char* guidOrName);
AVIS_TRACK_API int      AVIS_CALL AvisTrack_UnbindGuidA(const char* guidOrName);

#ifdef __cplusplus
}
#endif

#endif // AVIS_TRACKER_H
