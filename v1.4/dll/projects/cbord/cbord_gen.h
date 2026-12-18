#ifndef CBORD_GEN_H
#define CBORD_GEN_H

#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <stdint.h>
#include <ctype.h>

#ifndef MAX_PATH
#define MAX_PATH 260
#endif

typedef struct {
    char name[128];
    char module[64];
    char retType[128];
    char params[512];
    int  paramCount;
} CBORD_FUNC_REC;

typedef struct {
    char name[128];
    char value[256];
    int  isString;
} CBORD_CONST_REC;

typedef struct {
    char name[128];
    char definition[512];
    uint32_t byteSize;
} CBORD_TYPE_REC;

typedef struct {
    CBORD_FUNC_REC*  funcs;
    int              funcCount;
    int              funcCap;

    CBORD_CONST_REC* consts;
    int              constCount;
    int              constCap;

    CBORD_TYPE_REC*  types;
    int              typeCount;
    int              typeCap;
} CBORD_DB;

void CbDb_Init(CBORD_DB* db);
void CbDb_Free(CBORD_DB* db);
int  CbDb_FindFunc(const CBORD_DB* db, const char* name);

/* cbord_gen_parse.c */
int  CbParse_ExportsFile(CBORD_DB* db, const char* exportsPath);
int  CbParse_PreprocessedHeaders(CBORD_DB* db, const char* flatHeaderPath);
int  CbParse_DefinesFile(CBORD_DB* db, const char* defsPath);

/* cbord_gen_emit.c */
int  CbEmit_MasterHeader(const CBORD_DB* db, const char* outHeaderPath);
int  CbEmit_DefFile(const CBORD_DB* db, const char* outDefPath);
int  CbEmit_TypesLibSource(const CBORD_DB* db, const char* outCPath);
int  CbEmit_ConstsLibSource(const CBORD_DB* db, const char* outCPath);
int  CbEmit_FuncsLibSource(const CBORD_DB* db, const char* outCPath);

#endif /* CBORD_GEN_H */
