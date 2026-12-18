#ifndef FG_CONFIG_H
#define FG_CONFIG_H

#include "firegem.h"

void FG_Config_SetDefaults(FG_RunConfig* cfg);
void FG_Config_OptimizeForHardware(FG_RunConfig* cfg, const FG_SysProfile* profile, uint64_t model_size_mb);

#endif /* FG_CONFIG_H */
