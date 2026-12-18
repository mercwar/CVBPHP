#ifndef AVIS_MSVC_INTERNAL_H
#define AVIS_MSVC_INTERNAL_H

#include "avis_msvc.h"
#include <stddef.h>

typedef struct {
    char* data;
    size_t len;
    size_t cap;
} STR_BUF;

typedef struct {
    char** items;
    int    count;
    int    cap;
} STR_LIST;

typedef struct {
    char           id[128];
    AVIS_NODE_KIND kind;
    char           output[MAX_PATH];
    char           defFile[MAX_PATH];
    char           importLib[MAX_PATH];
    STR_LIST       inputs;
    STR_LIST       flags;
    STR_LIST       sysLibs;
} MSVC_NODE_OBJ;

typedef struct {
    char            projectName[128];
    char            rootDir[MAX_PATH];
    char            redistDir[MAX_PATH];
    STR_LIST        includeDirs;
    STR_LIST        libDirs;
    STR_LIST        defines;
    MSVC_NODE_OBJ** nodes;
    int             nodeCount;
    int             nodeCap;
} MSVC_JOB_OBJ;

typedef struct {
    char           id[128];
    AVIS_NODE_KIND kind;
    char           output[MAX_PATH];
    char           firstInput[MAX_PATH];
    char           workDir[MAX_PATH];
    char*          commandLine;
    int            status;
    int            exitCode;
    char*          logOutput;
} MSVC_PLAN_STEP;

typedef struct {
    char            projectName[128];
    char            rootDir[MAX_PATH];
    MSVC_PLAN_STEP* steps;
    int             stepCount;
} MSVC_PLAN_OBJ;

void  StrBuf_Init(STR_BUF* sb, size_t initialCap);
void  StrBuf_Append(STR_BUF* sb, const char* text);
char* StrBuf_Detach(STR_BUF* sb);

void  StrList_Add(STR_LIST* list, const char* str);
void  StrList_Free(STR_LIST* list);

int   AvisMsvc_RunCaptured(const char* cmdLine, const char* workDir, char** outLog, DWORD* outExitCode);

#endif /* AVIS_MSVC_INTERNAL_H */
