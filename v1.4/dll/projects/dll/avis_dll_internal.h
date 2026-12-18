#ifndef AVIS_DLL_INTERNAL_H
#define AVIS_DLL_INTERNAL_H

#ifndef AVIS_DLL_EXPORTS
#define AVIS_DLL_EXPORTS
#endif

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include "avis_dll.h"

#define MAX_LOADED_MODS  256
#define PROC_HASH_SLOTS  16384u

void AvisDll_Lock(void);
void AvisDll_Unlock(void);
void AvisDll_DestroyLock(void);

#endif // AVIS_DLL_INTERNAL_H
