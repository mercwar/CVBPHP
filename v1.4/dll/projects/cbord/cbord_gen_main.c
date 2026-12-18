#include "cbord_gen.h"

void CbDb_Init(CBORD_DB* db)
{
    memset(db, 0, sizeof(CBORD_DB));
}

void CbDb_Free(CBORD_DB* db)
{
    free(db->funcs);
    free(db->consts);
    free(db->types);
    memset(db, 0, sizeof(CBORD_DB));
}

int CbDb_FindFunc(const CBORD_DB* db, const char* name)
{
    int i;
    if (!db || !name) return -1;
    for (i = 0; i < db->funcCount; i++) {
        if (strcmp(db->funcs[i].name, name) == 0) return i;
    }
    return -1;
}

int main(int argc, char** argv)
{
    CBORD_DB db;
    const char* expPath;
    const char* flatPath;
    const char* defsPath;
    const char* outDir;
    char pathBuf[MAX_PATH];

    if (argc < 5) {
        fprintf(stderr, "Usage: cbord_gen.exe <exports.txt> <win_flat.h> <win_defs.h> <outDir>\n");
        return 1;
    }

    expPath  = argv[1];
    flatPath = argv[2];
    defsPath = argv[3];
    outDir   = argv[4];

    CbDb_Init(&db);

    printf("[1/4] Parsing System32 DLL exports...\n");
    CbParse_ExportsFile(&db, expPath);

    printf("[2/4] Parsing full preprocessed Windows.h declarations & types...\n");
    CbParse_PreprocessedHeaders(&db, flatPath);

    printf("[3/4] Parsing Windows.h preprocessor constants...\n");
    CbParse_DefinesFile(&db, defsPath);

    printf("[4/4] Emitting separate static library sources (funcs=%d, consts=%d, types=%d)...\n",
           db.funcCount, db.constCount, db.typeCount);

    snprintf(pathBuf, sizeof(pathBuf), "%s\\cbord_table.h", outDir);
    CbEmit_MasterHeader(&db, pathBuf);

    snprintf(pathBuf, sizeof(pathBuf), "%s\\cbord.def", outDir);
    CbEmit_DefFile(&db, pathBuf);

    snprintf(pathBuf, sizeof(pathBuf), "%s\\cbord_types.c", outDir);
    CbEmit_TypesLibSource(&db, pathBuf);

    snprintf(pathBuf, sizeof(pathBuf), "%s\\cbord_consts.c", outDir);
    CbEmit_ConstsLibSource(&db, pathBuf);

    snprintf(pathBuf, sizeof(pathBuf), "%s\\cbord_funcs.c", outDir);
    CbEmit_FuncsLibSource(&db, pathBuf);

    printf("Generated cbord_types.c, cbord_consts.c, cbord_funcs.c, cbord_table.h, cbord.def\n");
    CbDb_Free(&db);
    return 0;
}
