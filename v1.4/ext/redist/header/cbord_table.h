#ifndef CBORD_TABLE_H
#define CBORD_TABLE_H

#include <windows.h>
#include <stdint.h>

#define CBORD_TOTAL_FUNCS  6792
#define CBORD_TOTAL_CONSTS 21262
#define CBORD_TOTAL_TYPES  2385

typedef struct { const char* name; const char* module; const char* retType; const char* params; } CBORD_FUNC_INFO;
typedef struct { const char* name; int64_t numValue; const char* strValue; int isString; } CBORD_CONST_INFO;
typedef struct { const char* name; const char* definition; } CBORD_TYPE_INFO;

int                    CbTypes_GetCount(void);
const CBORD_TYPE_INFO* CbTypes_Find(const char* name);
int                    CbConsts_GetCount(void);
const CBORD_CONST_INFO* CbConsts_Find(const char* name);
int                    CbFuncs_GetCount(void);
const CBORD_FUNC_INFO* CbFuncs_Find(const char* name);
FARPROC                CbFuncs_ResolveProc(const char* name);

#endif /* CBORD_TABLE_H */
