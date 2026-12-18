#ifndef FG_EVENTS_H
#define FG_EVENTS_H

#include "firegem.h"

typedef struct FG_EventSlot {
    uint32_t            event_id;
    uint32_t            wm_msg_id;
    uint64_t            user_data;
    PFN_FG_EventHandler handler;
    char                name[FG_EVENT_NAME_LEN];
    int32_t             in_use;
} FG_EventSlot;

typedef struct FG_PromptSlot {
    char     name[FG_PROMPT_NAME_LEN];
    char*    text;
    uint32_t length;
    int32_t  in_use;
} FG_PromptSlot;

void             FG_Events_Init(uint32_t session_id, uint64_t target_hwnd, HMODULE hSelf);
void             FG_Events_Shutdown(void);
FG_SessionState* FG_Events_GetSession(void);
int32_t          FG_Events_SyncToAvisCData(void);
int32_t          FG_Events_RestoreFromAvisCData(void);

int32_t          FG_Prompt_SetText(const char* name, const char* utf8_text);
int32_t          FG_Prompt_LoadFile(const char* name, const char* file_path);
int32_t          FG_Prompt_Activate(const char* name);
const char*      FG_Prompt_GetText(const char* name);

uint32_t         FG_Event_Register(const char* name, uint32_t wm_msg_id, uint64_t user_data);
int32_t          FG_Event_BindHandler(const char* name, PFN_FG_EventHandler handler);
uint32_t         FG_Event_FindId(const char* name);
int64_t          FG_Event_TriggerByName(const char* name, uint64_t payload_ptr);
int64_t          FG_Event_TriggerById(uint32_t event_id, uint64_t payload_ptr);

#endif /* FG_EVENTS_H */
