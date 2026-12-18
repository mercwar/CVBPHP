#ifndef FG_MODEL_H
#define FG_MODEL_H

#include "firegem.h"
#include "llama.h"

typedef struct FG_Model {
    struct llama_model*   model;
    struct llama_context* ctx;
    FG_RunConfig          active_config;
    uint64_t              file_size_bytes;
} FG_Model;

FG_Model* FG_Model_Open(const char* model_path, const FG_RunConfig* config, char* err_buf, size_t err_len);
void      FG_Model_Close(FG_Model* fg_model);

#endif /* FG_MODEL_H */
