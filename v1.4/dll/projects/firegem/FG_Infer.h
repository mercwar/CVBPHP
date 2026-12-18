#ifndef FG_INFER_H
#define FG_INFER_H

#include "firegem.h"

int32_t FG_Infer_Generate(
    void*       model_handle,
    const char* user_prompt,
    char*       out_reply,
    int32_t     out_max_bytes,
    int32_t     max_tokens,
    float       temperature
);

#endif /* FG_INFER_H */
