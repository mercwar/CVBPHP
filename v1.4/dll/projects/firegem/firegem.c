#define FIREGEM_EXPORTS
#include "firegem.h"
#include "FG_Storage.h"
#include "FG_Config.h"
#include "FG_Events.h"
#include "FG_Model.h"
#include "FG_Infer.h"

#include "llama.h"

typedef void (WINAPI *PFN_Avis_WriteBootLogW)(const wchar_t* text);

static HMODULE g_hSelf         = NULL;
static char    g_last_error[512] = {0};
static int     g_backend_ready = 0;

static void FG_LogToAvisHost(const wchar_t* wide_msg) {
    HMODULE hAvis = GetModuleHandleW(L"avis.dll");
    if (hAvis && wide_msg) {
        PFN_Avis_WriteBootLogW pWriteLog = (PFN_Avis_WriteBootLogW)GetProcAddress(hAvis, "Avis_WriteBootLogW");
        if (pWriteLog) {
            pWriteLog(wide_msg);
        }
    }
}

FIREGEM_API int32_t AVIS_CALL firegem_isready(void) {
    return 1;
}

FIREGEM_API int32_t AVIS_CALL firegem_init(uint32_t session_id, uint64_t target_hwnd) {
    if (!g_backend_ready) {
        llama_backend_init();
        g_backend_ready = 1;
    }
    FG_Events_Init(session_id, target_hwnd, g_hSelf);
    g_last_error[0] = '\0';
    FG_LogToAvisHost(L"[firegem.dll] Session & CData initialized\r\n");
    return 1;
}

FIREGEM_API void AVIS_CALL firegem_shutdown(void) {
    FG_SessionState* sess = FG_Events_GetSession();
    if (sess && sess->fg_model_handle != 0) {
        firegem_model_unload((void*)(uintptr_t)sess->fg_model_handle);
    }
    FG_Events_Shutdown();
    if (g_backend_ready) {
        llama_backend_free();
        g_backend_ready = 0;
        FG_LogToAvisHost(L"[firegem.dll] llama_backend_free OK\r\n");
    }
}

/* --- Shared C Data Object (Session Identity & Cross-DLL Bridge) --- */

FIREGEM_API FG_SessionState* AVIS_CALL firegem_session_get(void) {
    return FG_Events_GetSession();
}

FIREGEM_API int32_t AVIS_CALL firegem_session_sync_cdata(void) {
    return FG_Events_SyncToAvisCData();
}

FIREGEM_API int32_t AVIS_CALL firegem_session_restore_cdata(void) {
    return FG_Events_RestoreFromAvisCData();
}

FIREGEM_API uint32_t AVIS_CALL firegem_session_id(void) {
    return FG_Events_GetSession()->session_id;
}

FIREGEM_API void AVIS_CALL firegem_session_set_hwnd(uint64_t target_hwnd) {
    FG_SessionState* sess = FG_Events_GetSession();
    sess->hTargetWnd = target_hwnd;
    FG_Events_SyncToAvisCData();
}

/* --- Loadable Prompts --- */

FIREGEM_API int32_t AVIS_CALL firegem_prompt_load_text(const char* prompt_name, const char* utf8_text) {
    return FG_Prompt_SetText(prompt_name, utf8_text);
}

FIREGEM_API int32_t AVIS_CALL firegem_prompt_load_file(const char* prompt_name, const char* file_path) {
    return FG_Prompt_LoadFile(prompt_name, file_path);
}

FIREGEM_API int32_t AVIS_CALL firegem_prompt_activate(const char* prompt_name) {
    return FG_Prompt_Activate(prompt_name);
}

FIREGEM_API const char* AVIS_CALL firegem_prompt_get_text(const char* prompt_name) {
    return FG_Prompt_GetText(prompt_name);
}

FIREGEM_API const char* AVIS_CALL firegem_prompt_active_text(void) {
    FG_SessionState* sess = FG_Events_GetSession();
    return (const char*)(uintptr_t)sess->active_prompt_ptr;
}

/* --- Loadable & Triggerable AVIS Events --- */

FIREGEM_API uint32_t AVIS_CALL firegem_event_register(const char* event_name, uint32_t wm_msg_id, uint64_t user_data) {
    return FG_Event_Register(event_name, wm_msg_id, user_data);
}

FIREGEM_API int32_t AVIS_CALL firegem_event_bind_handler(const char* event_name, PFN_FG_EventHandler handler) {
    return FG_Event_BindHandler(event_name, handler);
}

FIREGEM_API uint32_t AVIS_CALL firegem_event_find_id(const char* event_name) {
    return FG_Event_FindId(event_name);
}

FIREGEM_API int64_t AVIS_CALL firegem_event_trigger(const char* event_name, uint64_t payload_ptr) {
    return FG_Event_TriggerByName(event_name, payload_ptr);
}

FIREGEM_API int64_t AVIS_CALL firegem_event_trigger_id(uint32_t event_id, uint64_t payload_ptr) {
    return FG_Event_TriggerById(event_id, payload_ptr);
}

/* --- Hardware Tuning & Model Loader --- */

FIREGEM_API int32_t AVIS_CALL firegem_probe_system(const char* primary_drive, const char* secondary_drive, FG_SysProfile* out_profile) {
    return FG_Storage_Probe(primary_drive, secondary_drive, out_profile);
}

FIREGEM_API void AVIS_CALL firegem_config_default(FG_RunConfig* out_config) {
    FG_Config_SetDefaults(out_config);
}

FIREGEM_API void AVIS_CALL firegem_config_optimize(FG_RunConfig* out_config, const FG_SysProfile* profile, uint64_t model_size_mb) {
    FG_Config_OptimizeForHardware(out_config, profile, model_size_mb);
}

FIREGEM_API void* AVIS_CALL firegem_model_load(const char* model_path, const FG_RunConfig* config) {
    FG_Model* model;
    FG_SessionState* sess = FG_Events_GetSession();

    if (!g_backend_ready) {
        firegem_init(0, 0);
    }

    g_last_error[0] = '\0';
    model = FG_Model_Open(model_path, config, g_last_error, sizeof(g_last_error));
    if (model) {
        sess->fg_model_handle = (uint64_t)(uintptr_t)model;
        sess->llama_model_ptr = (uint64_t)(uintptr_t)model->model;
        sess->llama_ctx_ptr   = (uint64_t)(uintptr_t)model->ctx;
        FG_Events_SyncToAvisCData();
        FG_Event_TriggerByName("fg.model.loaded", sess->fg_model_handle);
        FG_LogToAvisHost(L"[firegem.dll] GGUF loaded & synced to CData session\r\n");
    }
    return (void*)model;
}

FIREGEM_API void AVIS_CALL firegem_model_unload(void* model_handle) {
    FG_SessionState* sess = FG_Events_GetSession();
    if (model_handle) {
        FG_Model_Close((FG_Model*)model_handle);
        if (sess->fg_model_handle == (uint64_t)(uintptr_t)model_handle) {
            sess->fg_model_handle = 0;
            sess->llama_model_ptr = 0;
            sess->llama_ctx_ptr   = 0;
            FG_Events_SyncToAvisCData();
        }
        FG_Event_TriggerByName("fg.model.unloaded", (uint64_t)(uintptr_t)model_handle);
        FG_LogToAvisHost(L"[firegem.dll] GGUF unloaded & CData cleared\r\n");
    }
}

FIREGEM_API int32_t AVIS_CALL firegem_model_is_loaded(void* model_handle) {
    FG_Model* m = (FG_Model*)model_handle;
    return (m && m->model && m->ctx) ? 1 : 0;
}

FIREGEM_API uint64_t AVIS_CALL firegem_model_size_bytes(void* model_handle) {
    FG_Model* m = (FG_Model*)model_handle;
    return m ? m->file_size_bytes : 0;
}

FIREGEM_API int32_t AVIS_CALL firegem_model_n_ctx(void* model_handle) {
    FG_Model* m = (FG_Model*)model_handle;
    return (m && m->ctx) ? (int32_t)llama_n_ctx(m->ctx) : 0;
}

FIREGEM_API void* AVIS_CALL firegem_get_llama_model(void* model_handle) {
    FG_Model* m = (FG_Model*)model_handle;
    return m ? (void*)m->model : NULL;
}

FIREGEM_API void* AVIS_CALL firegem_get_llama_context(void* model_handle) {
    FG_Model* m = (FG_Model*)model_handle;
    return m ? (void*)m->ctx : NULL;
}

FIREGEM_API const char* AVIS_CALL firegem_last_error(void) {
    return g_last_error;
}
FIREGEM_API int32_t AVIS_CALL firegem_generate(void* model_handle, const char* user_prompt, char* out_reply, int32_t out_max_bytes) {
    return FG_Infer_Generate(model_handle, user_prompt, out_reply, out_max_bytes, 256, 0.7f);
}



BOOL APIENTRY DllMain(HMODULE hModule, DWORD ul_reason_for_call, LPVOID lpReserved) {
    (void)lpReserved;
    if (ul_reason_for_call == DLL_PROCESS_ATTACH) {
        g_hSelf = hModule;
        DisableThreadLibraryCalls(hModule);
    } else if (ul_reason_for_call == DLL_PROCESS_DETACH && g_backend_ready) {
        llama_backend_free();
        g_backend_ready = 0;
    }
    return TRUE;
}
