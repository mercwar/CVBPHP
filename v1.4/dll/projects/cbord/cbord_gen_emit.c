#include "cbord_gen.h"

int CbEmit_MasterHeader(const CBORD_DB* db, const char* outHeaderPath)
{
    FILE* fp = NULL;
    if (fopen_s(&fp, outHeaderPath, "w") != 0 || !fp) return 0;

    fprintf(fp, "#ifndef CBORD_TABLE_H\n#define CBORD_TABLE_H\n\n");
    fprintf(fp, "#include <windows.h>\n#include <stdint.h>\n\n");
    fprintf(fp, "#define CBORD_TOTAL_FUNCS  %d\n", db->funcCount);
    fprintf(fp, "#define CBORD_TOTAL_CONSTS %d\n", db->constCount);
    fprintf(fp, "#define CBORD_TOTAL_TYPES  %d\n\n", db->typeCount);
    fprintf(fp, "typedef struct { const char* name; const char* module; const char* retType; const char* params; } CBORD_FUNC_INFO;\n");
    fprintf(fp, "typedef struct { const char* name; int64_t numValue; const char* strValue; int isString; } CBORD_CONST_INFO;\n");
    fprintf(fp, "typedef struct { const char* name; const char* definition; } CBORD_TYPE_INFO;\n\n");
    fprintf(fp, "int                    CbTypes_GetCount(void);\n");
    fprintf(fp, "const CBORD_TYPE_INFO* CbTypes_Find(const char* name);\n");
    fprintf(fp, "int                    CbConsts_GetCount(void);\n");
    fprintf(fp, "const CBORD_CONST_INFO* CbConsts_Find(const char* name);\n");
    fprintf(fp, "int                    CbFuncs_GetCount(void);\n");
    fprintf(fp, "const CBORD_FUNC_INFO* CbFuncs_Find(const char* name);\n");
    fprintf(fp, "FARPROC                CbFuncs_ResolveProc(const char* name);\n\n");
    fprintf(fp, "#endif /* CBORD_TABLE_H */\n");

    fclose(fp);
    return 1;
}

int CbEmit_DefFile(const CBORD_DB* db, const char* outDefPath)
{
    FILE* fp = NULL;
    (void)db;
    if (fopen_s(&fp, outDefPath, "w") != 0 || !fp) return 0;

    fprintf(fp, "LIBRARY cbord\nEXPORTS\n");
    fprintf(fp, "    API\n");
    fprintf(fp, "    Cbord_LookupFunc\n");
    fprintf(fp, "    Cbord_LookupConst\n");
    fprintf(fp, "    Cbord_LookupType\n");
    fprintf(fp, "    Cbord_Invoke\n");
    fprintf(fp, "    CbTypes_GetCount\n");
    fprintf(fp, "    CbTypes_Find\n");
    fprintf(fp, "    CbConsts_GetCount\n");
    fprintf(fp, "    CbConsts_Find\n");
    fprintf(fp, "    CbFuncs_GetCount\n");
    fprintf(fp, "    CbFuncs_Find\n");
    fprintf(fp, "    CbFuncs_ResolveProc\n");

    fclose(fp);
    return 1;
}

static void WriteEscapedCString(FILE* fp, const char* s)
{
    fputc('"', fp);
    for (; s && *s; s++) {
        if (*s == '"' || *s == (char)92) fputc((char)92, fp);
        if (*s == '\r' || *s == '\n') continue;
        fputc(*s, fp);
    }
    fputc('"', fp);
}

int CbEmit_TypesLibSource(const CBORD_DB* db, const char* outCPath)
{
    FILE* fp = NULL;
    int i;
    if (fopen_s(&fp, outCPath, "w") != 0 || !fp) return 0;

    fprintf(fp, "#include \"cbord_table.h\"\n#include <string.h>\n\n");
    fprintf(fp, "static const CBORD_TYPE_INFO g_cbordTypes[] = {\n");
    for (i = 0; i < db->typeCount; i++) {
        fprintf(fp, "    { ");
        WriteEscapedCString(fp, db->types[i].name);
        fprintf(fp, ", ");
        WriteEscapedCString(fp, db->types[i].definition);
        fprintf(fp, " },\n");
    }
    fprintf(fp, "    { NULL, NULL }\n};\n\n");
    fprintf(fp, "int CbTypes_GetCount(void) { return %d; }\n", db->typeCount);
    fprintf(fp, "const CBORD_TYPE_INFO* CbTypes_Find(const char* name) {\n");
    fprintf(fp, "    int i; if (!name) return NULL;\n");
    fprintf(fp, "    for (i = 0; g_cbordTypes[i].name; i++) {\n");
    fprintf(fp, "        if (strcmp(g_cbordTypes[i].name, name) == 0) return &g_cbordTypes[i];\n");
    fprintf(fp, "    }\n    return NULL;\n}\n");

    fclose(fp);
    return 1;
}

int CbEmit_ConstsLibSource(const CBORD_DB* db, const char* outCPath)
{
    FILE* fp = NULL;
    int i;
    if (fopen_s(&fp, outCPath, "w") != 0 || !fp) return 0;

    fprintf(fp, "#include \"cbord_table.h\"\n#include <string.h>\n\n");
    fprintf(fp, "static const CBORD_CONST_INFO g_cbordConsts[] = {\n");
    for (i = 0; i < db->constCount; i++) {
        fprintf(fp, "    { ");
        WriteEscapedCString(fp, db->consts[i].name);
        if (db->consts[i].isString) {
            fprintf(fp, ", 0, ");
            WriteEscapedCString(fp, db->consts[i].value);
            fprintf(fp, ", 1 },\n");
        } else {
            long long num = _strtoi64(db->consts[i].value, NULL, 0);
            fprintf(fp, ", %lldLL, NULL, 0 },\n", num);
        }
    }
    fprintf(fp, "    { NULL, 0, NULL, 0 }\n};\n\n");
    fprintf(fp, "int CbConsts_GetCount(void) { return %d; }\n", db->constCount);
    fprintf(fp, "const CBORD_CONST_INFO* CbConsts_Find(const char* name) {\n");
    fprintf(fp, "    int i; if (!name) return NULL;\n");
    fprintf(fp, "    for (i = 0; g_cbordConsts[i].name; i++) {\n");
    fprintf(fp, "        if (strcmp(g_cbordConsts[i].name, name) == 0) return &g_cbordConsts[i];\n");
    fprintf(fp, "    }\n    return NULL;\n}\n");

    fclose(fp);
    return 1;
}

int CbEmit_FuncsLibSource(const CBORD_DB* db, const char* outCPath)
{
    FILE* fp = NULL;
    int i;
    if (fopen_s(&fp, outCPath, "w") != 0 || !fp) return 0;

    fprintf(fp, "#include \"cbord_table.h\"\n#include <string.h>\n\n");
    fprintf(fp, "static const CBORD_FUNC_INFO g_cbordFuncs[] = {\n");
    for (i = 0; i < db->funcCount; i++) {
        fprintf(fp, "    { ");
        WriteEscapedCString(fp, db->funcs[i].name);
        fprintf(fp, ", ");
        WriteEscapedCString(fp, db->funcs[i].module);
        fprintf(fp, ", ");
        WriteEscapedCString(fp, db->funcs[i].retType);
        fprintf(fp, ", ");
        WriteEscapedCString(fp, db->funcs[i].params);
        fprintf(fp, " },\n");
    }
    fprintf(fp, "    { NULL, NULL, NULL, NULL }\n};\n\n");
    fprintf(fp, "int CbFuncs_GetCount(void) { return %d; }\n", db->funcCount);
    fprintf(fp, "const CBORD_FUNC_INFO* CbFuncs_Find(const char* name) {\n");
    fprintf(fp, "    int i; if (!name) return NULL;\n");
    fprintf(fp, "    for (i = 0; g_cbordFuncs[i].name; i++) {\n");
    fprintf(fp, "        if (strcmp(g_cbordFuncs[i].name, name) == 0) return &g_cbordFuncs[i];\n");
    fprintf(fp, "    }\n    return NULL;\n}\n\n");
    fprintf(fp, "FARPROC CbFuncs_ResolveProc(const char* name) {\n");
    fprintf(fp, "    const CBORD_FUNC_INFO* info = CbFuncs_Find(name);\n");
    fprintf(fp, "    HMODULE hMod;\n");
    fprintf(fp, "    if (!info) return NULL;\n");
    fprintf(fp, "    hMod = GetModuleHandleA(info->module);\n");
    fprintf(fp, "    if (!hMod) hMod = LoadLibraryA(info->module);\n");
    fprintf(fp, "    return hMod ? GetProcAddress(hMod, info->name) : NULL;\n");
    fprintf(fp, "}\n");

    fclose(fp);
    return 1;
}
