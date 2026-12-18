#ifndef FIREGEM_H
#define FIREGEM_H

#include <windows.h>
#include <stdint.h>

#ifndef AVIS_CALL
  #if defined(_WIN32) && !defined(_WIN64)
    #define AVIS_CALL __stdcall
  #else
    #define AVIS_CALL
  #endif
#endif

#if defined(FIREGEM_EXPORTS)
  #define FIREGEM_API __declspec(dllexport)
#else
  #define FIREGEM_API __declspec(dllimport)
#endif

#define FG_MAGIC_ID         0x46474D31U /* 'FGM1' */
#define FG_MAX_EVENTS       64
#define FG_MAX_PROMPTS      32
#define FG_EVENT_NAME_LEN   64
#define FG_PROMPT_NAME_LEN  64

#define WM_FG_EVENT_TRIGGER (WM_USER + 0x450)

#ifdef __cplusplus
extern "C" {
#endif

#pragma pack(push, 8)

typedef struct FG_RunConfig {
    char     primary_drive[8];      /* Offset  0: e.g. "C:\\" */
    char     secondary_drive[8];    /* Offset  8: e.g. "E:\\" */
    int32_t  use_mmap;              /* Offset 16: 1 = stream via Windows mmap/pagefile, 0 = fread */
    int32_t  use_mlock;             /* Offset 20: 0 = allow Windows paging, 1 = lock in RAM */
    int32_t  n_threads;             /* Offset 24: Generation threads */
    int32_t  n_threads_batch;       /* Offset 28: Prompt evaluation threads */
    uint32_t n_ctx;                 /* Offset 32: Context window size */
    uint32_t n_batch;               /* Offset 36: Logical batch size */
    uint32_t n_ubatch;              /* Offset 40: Physical micro-batch size */
    int32_t  n_gpu_layers;          /* Offset 44: 0 = CPU/RAM/Pagefile, >0 = GPU layer offload */
    int32_t  flash_attn;            /* Offset 48: -1 = auto, 0 = off, 1 = on */
    int32_t  kv_cache_f16;          /* Offset 52: 1 = F16 KV cache, 0 = Q8_0 quantized KV cache */
    int32_t  offload_kqv;           /* Offset 56: 1 = offload KQV to GPU if n_gpu_layers > 0 */
    int32_t  reserved;              /* Offset 60: 8-byte alignment padding (Total: 64 bytes) */
} FG_RunConfig;

typedef struct FG_SysProfile {
    uint64_t total_ram_mb;          /* Offset  0 */
    uint64_t avail_ram_mb;          /* Offset  8 */
    uint64_t total_pagefile_mb;     /* Offset 16 */
    uint64_t avail_pagefile_mb;     /* Offset 24 */
    uint64_t primary_free_mb;       /* Offset 32 */
    uint64_t secondary_free_mb;     /* Offset 40 */
    int32_t  logical_cores;         /* Offset 48 */
    int32_t  reserved;              /* Offset 52 (Total: 56 bytes) */
} FG_SysProfile;

typedef struct FG_SessionState {
    uint32_t magic;                 /* Offset  0: FG_MAGIC_ID (0x46474D31) */
    uint32_t session_id;            /* Offset  4: Unique session identifier */
    uint64_t hModule;               /* Offset  8: HMODULE of firegem.dll */
    uint64_t hTargetWnd;            /* Offset 16: AVIS IDE HWND for event notifications */
    uint64_t fg_model_handle;       /* Offset 24: Active FG_Model* pointer */
    uint64_t llama_model_ptr;       /* Offset 32: Raw struct llama_model* for external DLLs */
    uint64_t llama_ctx_ptr;         /* Offset 40: Raw struct llama_context* for external DLLs */
    uint64_t active_prompt_ptr;     /* Offset 48: Pointer to currently active UTF-8 prompt text */
    uint32_t active_prompt_len;     /* Offset 56: Byte length of active prompt */
    uint32_t last_event_id;         /* Offset 60: Most recently triggered event ID */
    char     last_event_name[64];   /* Offset 64: Name of last triggered event (Total: 128 bytes) */
} FG_SessionState;

#pragma pack(pop)

typedef int64_t (AVIS_CALL *PFN_FG_EventHandler)(uint32_t event_id, const char* event_name, uint64_t payload_ptr, uint64_t user_data);

/* Readiness & Backend Lifecycle */
FIREGEM_API int32_t          AVIS_CALL firegem_isready(void);
FIREGEM_API int32_t          AVIS_CALL firegem_init(uint32_t session_id, uint64_t target_hwnd);
FIREGEM_API void             AVIS_CALL firegem_shutdown(void);

/* Shared C Data Object (Session Identity & Cross-DLL Bridge) */
FIREGEM_API FG_SessionState* AVIS_CALL firegem_session_get(void);
FIREGEM_API int32_t          AVIS_CALL firegem_session_sync_cdata(void);
FIREGEM_API int32_t          AVIS_CALL firegem_session_restore_cdata(void);
FIREGEM_API uint32_t         AVIS_CALL firegem_session_id(void);
FIREGEM_API void             AVIS_CALL firegem_session_set_hwnd(uint64_t target_hwnd);

/* Loadable Prompts (Memory & File) */
FIREGEM_API int32_t          AVIS_CALL firegem_prompt_load_text(const char* prompt_name, const char* utf8_text);
FIREGEM_API int32_t          AVIS_CALL firegem_prompt_load_file(const char* prompt_name, const char* file_path);
FIREGEM_API int32_t          AVIS_CALL firegem_prompt_activate(const char* prompt_name);
FIREGEM_API const char*      AVIS_CALL firegem_prompt_get_text(const char* prompt_name);
FIREGEM_API const char*      AVIS_CALL firegem_prompt_active_text(void);

/* Loadable & Triggerable AVIS Events (CData Event Identifiers) */
FIREGEM_API uint32_t         AVIS_CALL firegem_event_register(const char* event_name, uint32_t wm_msg_id, uint64_t user_data);
FIREGEM_API int32_t          AVIS_CALL firegem_event_bind_handler(const char* event_name, PFN_FG_EventHandler handler);
FIREGEM_API uint32_t         AVIS_CALL firegem_event_find_id(const char* event_name);
FIREGEM_API int64_t          AVIS_CALL firegem_event_trigger(const char* event_name, uint64_t payload_ptr);
FIREGEM_API int64_t          AVIS_CALL firegem_event_trigger_id(uint32_t event_id, uint64_t payload_ptr);

/* Two-Drive & Windows Pagefile Hardware Tuning */
FIREGEM_API int32_t          AVIS_CALL firegem_probe_system(const char* primary_drive, const char* secondary_drive, FG_SysProfile* out_profile);
FIREGEM_API void             AVIS_CALL firegem_config_default(FG_RunConfig* out_config);
FIREGEM_API void             AVIS_CALL firegem_config_optimize(FG_RunConfig* out_config, const FG_SysProfile* profile, uint64_t model_size_mb);

/* Model Loading & Native Handle Accessors */
FIREGEM_API void*            AVIS_CALL firegem_model_load(const char* model_path, const FG_RunConfig* config);
FIREGEM_API void             AVIS_CALL firegem_model_unload(void* model_handle);
FIREGEM_API int32_t          AVIS_CALL firegem_model_is_loaded(void* model_handle);
FIREGEM_API uint64_t         AVIS_CALL firegem_model_size_bytes(void* model_handle);
FIREGEM_API int32_t          AVIS_CALL firegem_model_n_ctx(void* model_handle);
FIREGEM_API void*            AVIS_CALL firegem_get_llama_model(void* model_handle);
FIREGEM_API void*            AVIS_CALL firegem_get_llama_context(void* model_handle);
FIREGEM_API const char*      AVIS_CALL firegem_last_error(void);

/* Local Chat Inference (4-argument x64 fastcall compatible with AvisRuntime::callDll) */
FIREGEM_API int32_t          AVIS_CALL firegem_generate(void* model_handle, const char* user_prompt, char* out_reply, int32_t out_max_bytes);

#ifdef __cplusplus
}
#endif

#endif /* FIREGEM_H */
