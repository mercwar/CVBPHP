#include "FG_Config.h"
#include <string.h>

void FG_Config_OptimizeForHardware(
    FG_RunConfig* out_cfg,
    const FG_SysProfile* profile,
    uint64_t model_size_mb
) {
    int32_t cores;

    if (!out_cfg || !profile) {
        return;
    }

    memset(out_cfg, 0, sizeof(FG_RunConfig));

    cores = profile->logical_cores > 0 ? profile->logical_cores : 4;
    out_cfg->n_threads       = (cores > 2) ? (cores - 1) : 1;
    out_cfg->n_threads_batch = (cores > 2) ? (cores - 1) : 1;
    out_cfg->n_gpu_layers    = 0;

    /* Stream weights on demand from E:\ without pinning RAM */
    out_cfg->use_mmap  = 1;
    out_cfg->use_mlock = 0;

    if (profile->avail_ram_mb < 4096 || (model_size_mb > 0 && profile->avail_ram_mb < (model_size_mb + 1024))) {
        /* Sub-500 MB working-set profile for 16 GB systems under heavy IDE load */
        out_cfg->n_ctx        = 1024;
        out_cfg->n_batch      = 128;
        out_cfg->n_ubatch     = 64;
        out_cfg->kv_cache_f16 = 0;
    } else if (profile->avail_ram_mb < 6144) {
        out_cfg->n_ctx        = 2048;
        out_cfg->n_batch      = 256;
        out_cfg->n_ubatch     = 128;
        out_cfg->kv_cache_f16 = 0;
    } else {
        out_cfg->n_ctx        = 4096;
        out_cfg->n_batch      = 512;
        out_cfg->n_ubatch     = 256;
        out_cfg->kv_cache_f16 = 1;
    }
}

void FG_Config_SetDefaults(FG_RunConfig* cfg) {
    if (!cfg) {
        return;
    }

    SecureZeroMemory(cfg, sizeof(FG_RunConfig));

    strcpy_s(cfg->primary_drive, sizeof(cfg->primary_drive), "C:\\");
    strcpy_s(cfg->secondary_drive, sizeof(cfg->secondary_drive), "E:\\");

    cfg->use_mmap        = 1;
    cfg->use_mlock       = 0;
    cfg->n_threads       = 4;
    cfg->n_threads_batch = 4;
    cfg->n_ctx           = 4096;
    cfg->n_batch         = 512;
    cfg->n_ubatch        = 256;
    cfg->n_gpu_layers    = 0;
    cfg->flash_attn      = -1;
    cfg->kv_cache_f16    = 1;
    cfg->offload_kqv     = 0;
}



