#include "FG_Model.h"
#include "FG_Storage.h"
#include "FG_Config.h"
#include <stdlib.h>
#include <stdio.h>
#include <string.h>

FG_Model* FG_Model_Open(const char* model_path, const FG_RunConfig* config, char* err_buf, size_t err_len) {
    FG_Model* fg_model;
    FG_RunConfig cfg;
    FG_SysProfile sys_prof;
    struct llama_model_params mparams;
    struct llama_context_params cparams;
    uint64_t model_mb;

    if (!model_path || model_path[0] == '\0') {
        snprintf(err_buf, err_len, "Model path is empty");
        return NULL;
    }

    model_mb = FG_Storage_GetFileSizeMB(model_path);
    if (model_mb == 0) {
        snprintf(err_buf, err_len, "Model file not found or empty: %s", model_path);
        return NULL;
    }

    if (config) {
        memcpy(&cfg, config, sizeof(FG_RunConfig));
    } else {
        FG_Storage_Probe("C:\\", "E:\\", &sys_prof);
        FG_Config_OptimizeForHardware(&cfg, &sys_prof, model_mb);
    }

    FG_Storage_Probe(cfg.primary_drive, cfg.secondary_drive, &sys_prof);
    if ((sys_prof.avail_ram_mb + sys_prof.avail_pagefile_mb) < (model_mb + 512ULL)) {
        snprintf(
            err_buf,
            err_len,
            "Insufficient RAM + Pagefile (%llu MB free) for %llu MB GGUF",
            (unsigned long long)(sys_prof.avail_ram_mb + sys_prof.avail_pagefile_mb),
            (unsigned long long)model_mb
        );
        return NULL;
    }

    if (cfg.use_mmap) {
        FG_Storage_HintSequentialRead(model_path);
    }

    fg_model = (FG_Model*)calloc(1, sizeof(FG_Model));
    if (!fg_model) {
        snprintf(err_buf, err_len, "Out of memory allocating FG_Model");
        return NULL;
    }

    mparams = llama_model_default_params();
    mparams.n_gpu_layers = cfg.n_gpu_layers;

    fg_model->model = llama_model_load_from_file(model_path, mparams);
    if (!fg_model->model) {
        snprintf(err_buf, err_len, "llama_model_load_from_file failed: %s", model_path);
        free(fg_model);
        return NULL;
    }

    cparams = llama_context_default_params();
    cparams.n_ctx           = cfg.n_ctx > 0 ? cfg.n_ctx : 2048;
    cparams.n_batch         = cfg.n_batch > 0 ? cfg.n_batch : 512;
    cparams.n_ubatch        = cfg.n_ubatch > 0 ? cfg.n_ubatch : 256;
    cparams.n_threads       = cfg.n_threads > 0 ? cfg.n_threads : 4;
    cparams.n_threads_batch = cfg.n_threads_batch > 0 ? cfg.n_threads_batch : cparams.n_threads;
    cparams.offload_kqv     = (cfg.offload_kqv != 0);

    if (cfg.flash_attn == 1) {
        cparams.flash_attn_type = LLAMA_FLASH_ATTN_TYPE_ENABLED;
    } else if (cfg.flash_attn == 0) {
        cparams.flash_attn_type = LLAMA_FLASH_ATTN_TYPE_DISABLED;
    } else {
        cparams.flash_attn_type = LLAMA_FLASH_ATTN_TYPE_AUTO;
    }

    if (!cfg.kv_cache_f16) {
        cparams.type_k = GGML_TYPE_Q8_0;
        cparams.type_v = GGML_TYPE_Q8_0;
    }

    fg_model->ctx = llama_init_from_model(fg_model->model, cparams);
    if (!fg_model->ctx) {
        snprintf(err_buf, err_len, "llama_init_from_model failed (increase pagefile or reduce n_ctx)");
        llama_model_free(fg_model->model);
        free(fg_model);
        return NULL;
    }

    memcpy(&fg_model->active_config, &cfg, sizeof(FG_RunConfig));
    fg_model->file_size_bytes = (unsigned long long)llama_model_size(fg_model->model);

    return fg_model;
}

void FG_Model_Close(FG_Model* fg_model) {
    if (!fg_model) {
        return;
    }
    if (fg_model->ctx) {
        llama_free(fg_model->ctx);
        fg_model->ctx = NULL;
    }
    if (fg_model->model) {
        llama_model_free(fg_model->model);
        fg_model->model = NULL;
    }
    free(fg_model);
}
