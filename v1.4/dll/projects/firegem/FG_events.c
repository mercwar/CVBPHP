#include "FG_Events.h"
#include <stdlib.h>
#include <stdio.h>
#include <string.h>

typedef int      (*PFN_AvisPhp_SetCData)(const void* pData, uint32_t byteSize);
typedef uint32_t (*PFN_AvisPhp_GetCData)(void* outBuf, uint32_t maxBytes);

static FG_SessionState g_session;
static FG_EventSlot    g_events[FG_MAX_EVENTS];
static FG_PromptSlot   g_prompts[FG_MAX_PROMPTS];
static uint32_t        g_next_event_id = 0x1001U;

static uint32_t FG_HashName(const char* str) {
    uint32_t hash = 2166136261U;
    if (!str) return 0;
    while (*str) {
        hash ^= (uint8_t)(*str++);
        hash *= 16777619U;
    }
    return hash ? hash : 1U;
}

void FG_Events_Init(uint32_t session_id, uint64_t target_hwnd, HMODULE hSelf) {
    SecureZeroMemory(&g_session, sizeof(FG_SessionState));
    SecureZeroMemory(g_events, sizeof(g_events));
    SecureZeroMemory(g_prompts, sizeof(g_prompts));

    g_session.magic      = FG_MAGIC_ID;
    g_session.session_id = (session_id != 0) ? session_id : GetCurrentProcessId();
    g_session.hModule    = (uint64_t)(uintptr_t)hSelf;
    g_session.hTargetWnd = target_hwnd;

    /* Pre-register core lifecycle event identifiers */
    FG_Event_Register("fg.model.loaded",    WM_FG_EVENT_TRIGGER, 1);
    FG_Event_Register("fg.model.unloaded",  WM_FG_EVENT_TRIGGER, 2);
    FG_Event_Register("fg.prompt.ready",    WM_FG_EVENT_TRIGGER, 3);
    FG_Event_Register("fg.memory.write",    WM_FG_EVENT_TRIGGER, 4);

    FG_Events_SyncToAvisCData();
}

void FG_Events_Shutdown(void) {
    for (int i = 0; i < FG_MAX_PROMPTS; i++) {
        if (g_prompts[i].text) {
            free(g_prompts[i].text);
            g_prompts[i].text = NULL;
        }
        g_prompts[i].in_use = 0;
    }
    SecureZeroMemory(&g_session, sizeof(FG_SessionState));
    FG_Events_SyncToAvisCData();
}

FG_SessionState* FG_Events_GetSession(void) {
    return &g_session;
}

int32_t FG_Events_SyncToAvisCData(void) {
    HMODULE hAvisPhp = GetModuleHandleW(L"avis_php.dll");
    if (!hAvisPhp) {
        return 0;
    }
    PFN_AvisPhp_SetCData pSetCData = (PFN_AvisPhp_SetCData)GetProcAddress(hAvisPhp, "AvisPhp_SetCData");
    if (!pSetCData) {
        return 0;
    }
    return (int32_t)pSetCData(&g_session, (uint32_t)sizeof(FG_SessionState));
}

int32_t FG_Events_RestoreFromAvisCData(void) {
    FG_SessionState temp;
    HMODULE hAvisPhp = GetModuleHandleW(L"avis_php.dll");
    if (!hAvisPhp) {
        return 0;
    }
    PFN_AvisPhp_GetCData pGetCData = (PFN_AvisPhp_GetCData)GetProcAddress(hAvisPhp, "AvisPhp_GetCData");
    if (!pGetCData) {
        return 0;
    }
    SecureZeroMemory(&temp, sizeof(temp));
    if (pGetCData(&temp, (uint32_t)sizeof(FG_SessionState)) == sizeof(FG_SessionState) && temp.magic == FG_MAGIC_ID) {
        memcpy(&g_session, &temp, sizeof(FG_SessionState));
        return 1;
    }
    return 0;
}

int32_t FG_Prompt_SetText(const char* name, const char* utf8_text) {
    int free_idx = -1;
    if (!name || !name[0] || !utf8_text) {
        return 0;
    }

    for (int i = 0; i < FG_MAX_PROMPTS; i++) {
        if (g_prompts[i].in_use && _stricmp(g_prompts[i].name, name) == 0) {
            free_idx = i;
            break;
        }
        if (!g_prompts[i].in_use && free_idx == -1) {
            free_idx = i;
        }
    }

    if (free_idx == -1) {
        return 0;
    }

    if (g_prompts[free_idx].text) {
        free(g_prompts[free_idx].text);
        g_prompts[free_idx].text = NULL;
    }

    g_prompts[free_idx].text = _strdup(utf8_text);
    if (!g_prompts[free_idx].text) {
        g_prompts[free_idx].in_use = 0;
        return 0;
    }

    strncpy_s(g_prompts[free_idx].name, FG_PROMPT_NAME_LEN, name, _TRUNCATE);
    g_prompts[free_idx].length = (uint32_t)strlen(utf8_text);
    g_prompts[free_idx].in_use = 1;

    return FG_Prompt_Activate(name);
}

int32_t FG_Prompt_LoadFile(const char* name, const char* file_path) {
    FILE* fp = NULL;
    long fsize = 0;
    char* buf = NULL;
    int32_t ok = 0;

    if (!name || !file_path) {
        return 0;
    }

    if (fopen_s(&fp, file_path, "rb") != 0 || !fp) {
        return 0;
    }

    fseek(fp, 0, SEEK_END);
    fsize = ftell(fp);
    fseek(fp, 0, SEEK_SET);

    if (fsize > 0 && fsize < (16 * 1024 * 1024)) {
        buf = (char*)malloc((size_t)fsize + 1);
        if (buf) {
            size_t nread = fread(buf, 1, (size_t)fsize, fp);
            buf[nread] = '\0';
            ok = FG_Prompt_SetText(name, buf);
            free(buf);
        }
    }

    fclose(fp);
    return ok;
}

int32_t FG_Prompt_Activate(const char* name) {
    if (!name) {
        return 0;
    }
    for (int i = 0; i < FG_MAX_PROMPTS; i++) {
        if (g_prompts[i].in_use && _stricmp(g_prompts[i].name, name) == 0) {
            g_session.active_prompt_ptr = (uint64_t)(uintptr_t)g_prompts[i].text;
            g_session.active_prompt_len = g_prompts[i].length;
            FG_Events_SyncToAvisCData();
            FG_Event_TriggerByName("fg.prompt.ready", g_session.active_prompt_ptr);
            return 1;
        }
    }
    return 0;
}

const char* FG_Prompt_GetText(const char* name) {
    if (!name) {
        return NULL;
    }
    for (int i = 0; i < FG_MAX_PROMPTS; i++) {
        if (g_prompts[i].in_use && _stricmp(g_prompts[i].name, name) == 0) {
            return g_prompts[i].text;
        }
    }
    return NULL;
}

uint32_t FG_Event_Register(const char* name, uint32_t wm_msg_id, uint64_t user_data) {
    int free_idx = -1;
    if (!name || !name[0]) {
        return 0;
    }

    for (int i = 0; i < FG_MAX_EVENTS; i++) {
        if (g_events[i].in_use && _stricmp(g_events[i].name, name) == 0) {
            g_events[i].wm_msg_id = (wm_msg_id != 0) ? wm_msg_id : WM_FG_EVENT_TRIGGER;
            g_events[i].user_data = user_data;
            return g_events[i].event_id;
        }
        if (!g_events[i].in_use && free_idx == -1) {
            free_idx = i;
        }
    }

    if (free_idx == -1) {
        return 0;
    }

    g_events[free_idx].event_id  = (FG_HashName(name) & 0x00FFFFFFU) | ((g_next_event_id++ & 0xFFU) << 24);
    g_events[free_idx].wm_msg_id = (wm_msg_id != 0) ? wm_msg_id : WM_FG_EVENT_TRIGGER;
    g_events[free_idx].user_data = user_data;
    g_events[free_idx].handler   = NULL;
    strncpy_s(g_events[free_idx].name, FG_EVENT_NAME_LEN, name, _TRUNCATE);
    g_events[free_idx].in_use    = 1;

    return g_events[free_idx].event_id;
}

int32_t FG_Event_BindHandler(const char* name, PFN_FG_EventHandler handler) {
    if (!name) {
        return 0;
    }
    for (int i = 0; i < FG_MAX_EVENTS; i++) {
        if (g_events[i].in_use && _stricmp(g_events[i].name, name) == 0) {
            g_events[i].handler = handler;
            return 1;
        }
    }
    return 0;
}

uint32_t FG_Event_FindId(const char* name) {
    if (!name) {
        return 0;
    }
    for (int i = 0; i < FG_MAX_EVENTS; i++) {
        if (g_events[i].in_use && _stricmp(g_events[i].name, name) == 0) {
            return g_events[i].event_id;
        }
    }
    return 0;
}

static int64_t FG_Event_DispatchSlot(FG_EventSlot* slot, uint64_t payload_ptr) {
    int64_t result = 1;

    g_session.last_event_id = slot->event_id;
    strncpy_s(g_session.last_event_name, sizeof(g_session.last_event_name), slot->name, _TRUNCATE);
    FG_Events_SyncToAvisCData();

    /* 1. Invoke bound native C DLL handler if attached */
    if (slot->handler) {
        result = slot->handler(slot->event_id, slot->name, payload_ptr, slot->user_data);
    }

    /* 2. Notify AVIS IDE window handle so AVIS scripts / event loops catch the identifier */
    if (g_session.hTargetWnd != 0) {
        HWND hwnd = (HWND)(uintptr_t)g_session.hTargetWnd;
        if (IsWindow(hwnd)) {
            PostMessageW(hwnd, slot->wm_msg_id, (WPARAM)slot->event_id, (LPARAM)payload_ptr);
        }
    }

    return result;
}

int64_t FG_Event_TriggerByName(const char* name, uint64_t payload_ptr) {
    if (!name) {
        return 0;
    }
    for (int i = 0; i < FG_MAX_EVENTS; i++) {
        if (g_events[i].in_use && _stricmp(g_events[i].name, name) == 0) {
            return FG_Event_DispatchSlot(&g_events[i], payload_ptr);
        }
    }
    return 0;
}

int64_t FG_Event_TriggerById(uint32_t event_id, uint64_t payload_ptr) {
    if (event_id == 0) {
        return 0;
    }
    for (int i = 0; i < FG_MAX_EVENTS; i++) {
        if (g_events[i].in_use && g_events[i].event_id == event_id) {
            return FG_Event_DispatchSlot(&g_events[i], payload_ptr);
        }
    }
    return 0;
}
