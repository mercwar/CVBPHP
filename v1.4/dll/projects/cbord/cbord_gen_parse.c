#include "cbord_gen.h"

static void TrimInPlace(char* s)
{
    size_t len;
    char* p = s;
    while (*p && isspace((unsigned char)*p)) p++;
    if (p != s) memmove(s, p, strlen(p) + 1);
    len = strlen(s);
    while (len > 0 && isspace((unsigned char)s[len - 1])) {
        s[--len] = '\0';
    }
}

static void AddFunc(CBORD_DB* db, const char* name, const char* mod)
{
    if (!name || !*name || CbDb_FindFunc(db, name) >= 0) return;
    if (db->funcCount == db->funcCap) {
        int nextCap = db->funcCap ? db->funcCap * 2 : 4096;
        CBORD_FUNC_REC* next = (CBORD_FUNC_REC*)realloc(db->funcs, (size_t)nextCap * sizeof(CBORD_FUNC_REC));
        if (!next) return;
        db->funcs = next;
        db->funcCap = nextCap;
    }
    memset(&db->funcs[db->funcCount], 0, sizeof(CBORD_FUNC_REC));
    strncpy_s(db->funcs[db->funcCount].name, sizeof(db->funcs[0].name), name, _TRUNCATE);
    strncpy_s(db->funcs[db->funcCount].module, sizeof(db->funcs[0].module), mod, _TRUNCATE);
    strncpy_s(db->funcs[db->funcCount].retType, sizeof(db->funcs[0].retType), "intptr_t", _TRUNCATE);
    strncpy_s(db->funcs[db->funcCount].params, sizeof(db->funcs[0].params), "void", _TRUNCATE);
    db->funcCount++;
}

static void AddConst(CBORD_DB* db, const char* name, const char* val, int isStr)
{
    if (!name || !*name || !val || !*val) return;
    if (db->constCount == db->constCap) {
        int nextCap = db->constCap ? db->constCap * 2 : 8192;
        CBORD_CONST_REC* next = (CBORD_CONST_REC*)realloc(db->consts, (size_t)nextCap * sizeof(CBORD_CONST_REC));
        if (!next) return;
        db->consts = next;
        db->constCap = nextCap;
    }
    memset(&db->consts[db->constCount], 0, sizeof(CBORD_CONST_REC));
    strncpy_s(db->consts[db->constCount].name, sizeof(db->consts[0].name), name, _TRUNCATE);
    strncpy_s(db->consts[db->constCount].value, sizeof(db->consts[0].value), val, _TRUNCATE);
    db->consts[db->constCount].isString = isStr;
    db->constCount++;
}

static void AddType(CBORD_DB* db, const char* name, const char* defText)
{
    if (!name || !*name) return;
    if (db->typeCount == db->typeCap) {
        int nextCap = db->typeCap ? db->typeCap * 2 : 4096;
        CBORD_TYPE_REC* next = (CBORD_TYPE_REC*)realloc(db->types, (size_t)nextCap * sizeof(CBORD_TYPE_REC));
        if (!next) return;
        db->types = next;
        db->typeCap = nextCap;
    }
    memset(&db->types[db->typeCount], 0, sizeof(CBORD_TYPE_REC));
    strncpy_s(db->types[db->typeCount].name, sizeof(db->types[0].name), name, _TRUNCATE);
    strncpy_s(db->types[db->typeCount].definition, sizeof(db->types[0].definition), defText, _TRUNCATE);
    db->typeCount++;
}

int CbParse_ExportsFile(CBORD_DB* db, const char* exportsPath)
{
    FILE* fp = NULL;
    char line[1024];
    char curMod[64] = "kernel32";

    if (fopen_s(&fp, exportsPath, "r") != 0 || !fp) return 0;

    while (fgets(line, sizeof(line), fp)) {
        TrimInPlace(line);
        if (strncmp(line, "DLL_MODULE:", 11) == 0) {
            strncpy_s(curMod, sizeof(curMod), line + 11, _TRUNCATE);
            TrimInPlace(curMod);
            continue;
        }
        /* Match dumpbin /exports lines: ordinal hint RVA name */
        int ord = 0;
        unsigned int hint = 0, rva = 0;
        char sym[256] = {0};
        if (sscanf_s(line, "%d %x %x %255s", &ord, &hint, &rva, sym, (unsigned)sizeof(sym)) == 4) {
            if (isalpha((unsigned char)sym[0]) || sym[0] == '_') {
                AddFunc(db, sym, curMod);
            }
        }
    }

    fclose(fp);
    return 1;
}

int CbParse_PreprocessedHeaders(CBORD_DB* db, const char* flatHeaderPath)
{
    FILE* fp = NULL;
    char line[4096];

    if (fopen_s(&fp, flatHeaderPath, "r") != 0 || !fp) return 0;

    while (fgets(line, sizeof(line), fp)) {
        TrimInPlace(line);
        if (!line[0] || line[0] == '#') continue;

        /* Capture typedef lines */
        if (strncmp(line, "typedef ", 8) == 0 && strchr(line, ';')) {
            char copy[512];
            char* semi;
            strncpy_s(copy, sizeof(copy), line, _TRUNCATE);
            semi = strrchr(copy, ';');
            if (semi) {
                char* tok = semi - 1;
                *semi = '\0';
                while (tok > copy && (isalnum((unsigned char)*tok) || *tok == '_')) tok--;
                if (*tok && !isalnum((unsigned char)*tok) && *tok != '_') tok++;
                if (*tok) {
                    AddType(db, tok, line);
                }
            }
            continue;
        }

        /* Match function prototypes ending in ");" against System32 exports */
        char* lparen = strchr(line, '(');
        char* rparen = strrchr(line, ')');
        if (lparen && rparen && rparen > lparen && strchr(rparen, ';')) {
            char head[512] = {0};
            size_t headLen = (size_t)(lparen - line);
            if (headLen < sizeof(head)) {
                char* nameEnd;
                char* nameStart;
                int idx;

                memcpy(head, line, headLen);
                head[headLen] = '\0';
                TrimInPlace(head);

                nameEnd = head + strlen(head);
                while (nameEnd > head && isspace((unsigned char)*(nameEnd - 1))) nameEnd--;
                *nameEnd = '\0';

                nameStart = nameEnd;
                while (nameStart > head && (isalnum((unsigned char)*(nameStart - 1)) || *(nameStart - 1) == '_')) {
                    nameStart--;
                }

                idx = CbDb_FindFunc(db, nameStart);
                if (idx >= 0) {
                    size_t paramLen = (size_t)(rparen - (lparen + 1));
                    if (paramLen > 0 && paramLen < sizeof(db->funcs[idx].params)) {
                        memcpy(db->funcs[idx].params, lparen + 1, paramLen);
                        db->funcs[idx].params[paramLen] = '\0';
                        TrimInPlace(db->funcs[idx].params);
                    }
                    if (nameStart > head) {
                        *nameStart = '\0';
                        TrimInPlace(head);
                        if (head[0]) {
                            strncpy_s(db->funcs[idx].retType, sizeof(db->funcs[idx].retType), head, _TRUNCATE);
                        }
                    }
                }
            }
        }
    }

    fclose(fp);
    return 1;
}

int CbParse_DefinesFile(CBORD_DB* db, const char* defsPath)
{
    FILE* fp = NULL;
    char line[2048];

    if (fopen_s(&fp, defsPath, "r") != 0 || !fp) return 0;

    while (fgets(line, sizeof(line), fp)) {
        char name[128] = {0};
        char* p;
        TrimInPlace(line);
        if (strncmp(line, "#define ", 8) != 0) continue;

        p = line + 8;
        while (*p && isspace((unsigned char)*p)) p++;

        size_t n = 0;
        while (*p && (isalnum((unsigned char)*p) || *p == '_') && n + 1 < sizeof(name)) {
            name[n++] = *p++;
        }
        name[n] = '\0';

        /* Skip function-like macros "#define FOO(x)" */
        if (*p == '(' || n == 0) continue;

        while (*p && isspace((unsigned char)*p)) p++;
        if (!*p) continue;

        /* Keep clean numeric / hex / string literal constants */
        if (*p == '"') {
            AddConst(db, name, p, 1);
        } else if (isdigit((unsigned char)*p) || *p == '-' || (*p == '(' && isdigit((unsigned char)p[1]))) {
            AddConst(db, name, p, 0);
        }
    }

    fclose(fp);
    return 1;
}
