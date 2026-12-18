#ifndef FG_STORAGE_H
#define FG_STORAGE_H

#include "firegem.h"

int32_t  FG_Storage_Probe(const char* primary_drive, const char* secondary_drive, FG_SysProfile* out_profile);
uint64_t FG_Storage_GetFileSizeMB(const char* file_path);
void     FG_Storage_HintSequentialRead(const char* file_path);

#endif /* FG_STORAGE_H */
