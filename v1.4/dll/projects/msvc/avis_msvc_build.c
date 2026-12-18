#ifndef AVIS_MSVC_EXPORTS
#define AVIS_MSVC_EXPORTS
#endif

#include "avis_msvc_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static int GetFileWriteTime(const char* path, FILETIME* outFt)
{
    WIN32_FILE_ATTRIBUTE_DATA fad;
    if (!path || !*path) return 0;
    if (!GetFileAttributesExA(path, GetFileExInfoStandard, &fad)) return 0;
    *outFt = fad.ftLastWriteTime;
    return 1;
}

static int IsNodeUpToDate(const MSVC_NODE_OBJ* node)
{
    FILETIME outFt;
    int i;

    if (!node || !node->output[0] || node->inputs.count == 0) return 0;
    if (!GetFileWriteTime(node->output, &outFt)) return 0;

    for (i = 0; i < node->inputs.count; i++) {
        FILETIME inFt;
        if (!GetFileWriteTime(node->inputs.items[i], &inFt)) return 0;
        if (CompareFileTime(&inFt, &outFt) > 0) return 0;
    }
    return 1;
}

static void EnsureParentDirectory(const char* filePath)
{
    char dir[MAX_PATH];
    char* p;
    if (!filePath || !*filePath) return;
    strncpy_s(dir, sizeof(dir), filePath, _TRUNCATE);
    p = strrchr(dir, '\\');
    if (!p) p = strrchr(dir, '/');
    if (!p) return;
    *p = '\0';

    for (p = dir + 3; *p; p++) {
        if (*p == '\\' || *p == '/') {
            char saved = *p;
            *p = '\0';
            CreateDirectoryA(dir, NULL);
            *p = saved;
        }
    }
    CreateDirectoryA(dir, NULL);
}

AVIS_MSVC_API AVIS_MSVC_JOB AvisMsvc_CreateJob(const char* projectName, const char* rootDir, const char* redistDir)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)calloc(1, sizeof(MSVC_JOB_OBJ));
    if (!job) return NULL;
    if (projectName) strncpy_s(job->projectName, sizeof(job->projectName), projectName, _TRUNCATE);
    if (rootDir)     strncpy_s(job->rootDir, sizeof(job->rootDir), rootDir, _TRUNCATE);
    if (redistDir)   strncpy_s(job->redistDir, sizeof(job->redistDir), redistDir, _TRUNCATE);
    return (AVIS_MSVC_JOB)job;
}

AVIS_MSVC_API void AvisMsvc_AddIncludeDir(AVIS_MSVC_JOB jobHandle, const char* dirPath)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
    if (job) StrList_Add(&job->includeDirs, dirPath);
}

AVIS_MSVC_API void AvisMsvc_AddLibDir(AVIS_MSVC_JOB jobHandle, const char* dirPath)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
    if (job) StrList_Add(&job->libDirs, dirPath);
}

AVIS_MSVC_API void AvisMsvc_AddDefine(AVIS_MSVC_JOB jobHandle, const char* macroDef)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
    if (job) StrList_Add(&job->defines, macroDef);
}

AVIS_MSVC_API void AvisMsvc_FreeJob(AVIS_MSVC_JOB jobHandle)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
    int i;
    if (!job) return;

    StrList_Free(&job->includeDirs);
    StrList_Free(&job->libDirs);
    StrList_Free(&job->defines);

    for (i = 0; i < job->nodeCount; i++) {
        MSVC_NODE_OBJ* n = job->nodes[i];
        if (n) {
            StrList_Free(&n->inputs);
            StrList_Free(&n->flags);
            StrList_Free(&n->sysLibs);
            free(n);
        }
    }
    free(job->nodes);
    free(job);
}

AVIS_MSVC_API AVIS_MSVC_NODE AvisMsvc_AddNode(AVIS_MSVC_JOB jobHandle, const char* nodeId, AVIS_NODE_KIND kind, const char* outputPath)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
    MSVC_NODE_OBJ* node;

    if (!job) return NULL;
    node = (MSVC_NODE_OBJ*)calloc(1, sizeof(MSVC_NODE_OBJ));
    if (!node) return NULL;

    if (nodeId)     strncpy_s(node->id, sizeof(node->id), nodeId, _TRUNCATE);
    if (outputPath) strncpy_s(node->output, sizeof(node->output), outputPath, _TRUNCATE);
    node->kind = kind;

    if (job->nodeCount == job->nodeCap) {
        int newCap = job->nodeCap ? job->nodeCap * 2 : 16;
        MSVC_NODE_OBJ** next = (MSVC_NODE_OBJ**)realloc(job->nodes, (size_t)newCap * sizeof(MSVC_NODE_OBJ*));
        if (!next) {
            free(node);
            return NULL;
        }
        job->nodes = next;
        job->nodeCap = newCap;
    }
    job->nodes[job->nodeCount++] = node;
    return (AVIS_MSVC_NODE)node;
}

AVIS_MSVC_API void AvisMsvc_NodeAddInput(AVIS_MSVC_NODE nodeHandle, const char* inputPath)
{
    MSVC_NODE_OBJ* node = (MSVC_NODE_OBJ*)nodeHandle;
    if (node) StrList_Add(&node->inputs, inputPath);
}

AVIS_MSVC_API void AvisMsvc_NodeAddFlag(AVIS_MSVC_NODE nodeHandle, const char* flag)
{
    MSVC_NODE_OBJ* node = (MSVC_NODE_OBJ*)nodeHandle;
    if (node) StrList_Add(&node->flags, flag);
}

AVIS_MSVC_API void AvisMsvc_NodeAddSysLib(AVIS_MSVC_NODE nodeHandle, const char* libName)
{
    MSVC_NODE_OBJ* node = (MSVC_NODE_OBJ*)nodeHandle;
    if (node) StrList_Add(&node->sysLibs, libName);
}

AVIS_MSVC_API void AvisMsvc_NodeSetDefFile(AVIS_MSVC_NODE nodeHandle, const char* defPath)
{
    MSVC_NODE_OBJ* node = (MSVC_NODE_OBJ*)nodeHandle;
    if (node && defPath) strncpy_s(node->defFile, sizeof(node->defFile), defPath, _TRUNCATE);
}

AVIS_MSVC_API void AvisMsvc_NodeSetImportLib(AVIS_MSVC_NODE nodeHandle, const char* impLibPath)
{
    MSVC_NODE_OBJ* node = (MSVC_NODE_OBJ*)nodeHandle;
    if (node && impLibPath) strncpy_s(node->importLib, sizeof(node->importLib), impLibPath, _TRUNCATE);
}

static char* BuildNodeCommandLine(const MSVC_JOB_OBJ* job, const MSVC_NODE_OBJ* node)
{
    STR_BUF cmd;
    int i;

    StrBuf_Init(&cmd, 512);

    if (node->kind == AVIS_NODE_RESOURCE) {
        StrBuf_Append(&cmd, "\"");
        StrBuf_Append(&cmd, AvisMsvc_GetRcPath());
        StrBuf_Append(&cmd, "\"");
        for (i = 0; i < node->flags.count; i++) {
            StrBuf_Append(&cmd, " ");
            StrBuf_Append(&cmd, node->flags.items[i]);
        }
        for (i = 0; i < job->includeDirs.count; i++) {
            StrBuf_Append(&cmd, " /I\"");
            StrBuf_Append(&cmd, job->includeDirs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->output[0]) {
            StrBuf_Append(&cmd, " /fo \"");
            StrBuf_Append(&cmd, node->output);
            StrBuf_Append(&cmd, "\"");
        }
        for (i = 0; i < node->inputs.count; i++) {
            StrBuf_Append(&cmd, " \"");
            StrBuf_Append(&cmd, node->inputs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
    } else if (node->kind == AVIS_NODE_COMPILE) {
        StrBuf_Append(&cmd, "\"");
        StrBuf_Append(&cmd, AvisMsvc_GetClPath());
        StrBuf_Append(&cmd, "\" /nologo /c");
        for (i = 0; i < node->flags.count; i++) {
            StrBuf_Append(&cmd, " ");
            StrBuf_Append(&cmd, node->flags.items[i]);
        }
        for (i = 0; i < job->defines.count; i++) {
            StrBuf_Append(&cmd, " /D");
            StrBuf_Append(&cmd, job->defines.items[i]);
        }
        for (i = 0; i < job->includeDirs.count; i++) {
            StrBuf_Append(&cmd, " /I\"");
            StrBuf_Append(&cmd, job->includeDirs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->output[0]) {
            StrBuf_Append(&cmd, " /Fo:\"");
            StrBuf_Append(&cmd, node->output);
            StrBuf_Append(&cmd, "\"");
        }
        for (i = 0; i < node->inputs.count; i++) {
            StrBuf_Append(&cmd, " \"");
            StrBuf_Append(&cmd, node->inputs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
    } else if (node->kind == AVIS_NODE_IMPORT_LIB) {
        StrBuf_Append(&cmd, "\"");
        StrBuf_Append(&cmd, AvisMsvc_GetLibPath());
        StrBuf_Append(&cmd, "\" /nologo /MACHINE:X64");
        for (i = 0; i < node->flags.count; i++) {
            StrBuf_Append(&cmd, " ");
            StrBuf_Append(&cmd, node->flags.items[i]);
        }
        if (node->output[0]) {
            StrBuf_Append(&cmd, " /OUT:\"");
            StrBuf_Append(&cmd, node->output);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->inputs.count > 0) {
            StrBuf_Append(&cmd, " /DEF:\"");
            StrBuf_Append(&cmd, node->inputs.items[0]);
            StrBuf_Append(&cmd, "\"");
        }
    } else if (node->kind == AVIS_NODE_LINK_DLL || node->kind == AVIS_NODE_LINK_EXE) {
        StrBuf_Append(&cmd, "\"");
        StrBuf_Append(&cmd, AvisMsvc_GetLinkPath());
        StrBuf_Append(&cmd, node->kind == AVIS_NODE_LINK_DLL ? "\" /nologo /DLL /MACHINE:X64" : "\" /nologo /MACHINE:X64");
        for (i = 0; i < node->flags.count; i++) {
            StrBuf_Append(&cmd, " ");
            StrBuf_Append(&cmd, node->flags.items[i]);
        }
        for (i = 0; i < job->libDirs.count; i++) {
            StrBuf_Append(&cmd, " /LIBPATH:\"");
            StrBuf_Append(&cmd, job->libDirs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->defFile[0]) {
            StrBuf_Append(&cmd, " /DEF:\"");
            StrBuf_Append(&cmd, node->defFile);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->importLib[0]) {
            StrBuf_Append(&cmd, " /IMPLIB:\"");
            StrBuf_Append(&cmd, node->importLib);
            StrBuf_Append(&cmd, "\"");
        }
        if (node->output[0]) {
            StrBuf_Append(&cmd, " /OUT:\"");
            StrBuf_Append(&cmd, node->output);
            StrBuf_Append(&cmd, "\"");
        }
        for (i = 0; i < node->inputs.count; i++) {
            StrBuf_Append(&cmd, " \"");
            StrBuf_Append(&cmd, node->inputs.items[i]);
            StrBuf_Append(&cmd, "\"");
        }
        for (i = 0; i < node->sysLibs.count; i++) {
            StrBuf_Append(&cmd, " ");
            StrBuf_Append(&cmd, node->sysLibs.items[i]);
        }
    } else if (node->kind == AVIS_NODE_STAGE_COPY) {
        if (node->inputs.count > 0 && node->output[0]) {
            StrBuf_Append(&cmd, "copy /y \"");
            StrBuf_Append(&cmd, node->inputs.items[0]);
            StrBuf_Append(&cmd, "\" \"");
            StrBuf_Append(&cmd, node->output);
            StrBuf_Append(&cmd, "\"");
        }
    }

    return StrBuf_Detach(&cmd);
}

AVIS_MSVC_API AVIS_MSVC_PLAN AvisMsvc_PreprocessJob(AVIS_MSVC_JOB jobHandle, int forceRebuild)
{
    MSVC_JOB_OBJ* job = (MSVC_JOB_OBJ*)jobHandle;
MSVC_PLAN_OBJ* plan;
int i;
if (!job) return NULL;
AvisMsvc_IsToolchainLoaded();
plan = (MSVC_PLAN_OBJ*)calloc(1, sizeof(MSVC_PLAN_OBJ));
if (!plan) return NULL;
strncpy_s(plan->projectName, sizeof(plan->projectName), job->projectName, _TRUNCATE);
strncpy_s(plan->rootDir, sizeof(plan->rootDir), job->rootDir, _TRUNCATE);
plan->stepCount = job->nodeCount;
if (plan->stepCount > 0) {
plan->steps = (MSVC_PLAN_STEP*)calloc((size_t)plan->stepCount, sizeof(MSVC_PLAN_STEP));
if (!plan->steps) {
free(plan);
return NULL;
}
}
for (i = 0; i < job->nodeCount; i++) {
MSVC_NODE_OBJ* n = job->nodes[i];
MSVC_PLAN_STEP* s = &plan->steps[i];
strncpy_s(s->id, sizeof(s->id), n->id, _TRUNCATE);
strncpy_s(s->output, sizeof(s->output), n->output, _TRUNCATE);
strncpy_s(s->workDir, sizeof(s->workDir), job->rootDir, _TRUNCATE);
if (n->inputs.count > 0) {
strncpy_s(s->firstInput, sizeof(s->firstInput), n->inputs.items[0], _TRUNCATE);
}
s->kind = n->kind;
s->commandLine = BuildNodeCommandLine(job, n);
s->status = (!forceRebuild && IsNodeUpToDate(n)) ? AVIS_STEP_SKIPPED : AVIS_STEP_READY;
}
return (AVIS_MSVC_PLAN)plan;
}
AVIS_MSVC_API int AvisMsvc_ExecuteStep(AVIS_MSVC_PLAN planHandle, int index)
{
MSVC_PLAN_OBJ* plan = (MSVC_PLAN_OBJ*)planHandle;
MSVC_PLAN_STEP* s;
DWORD ec = 0;
if (!plan || index < 0 || index >= plan->stepCount) return 0;
s = &plan->steps[index];
if (s->status == AVIS_STEP_SKIPPED) return 1;
EnsureParentDirectory(s->output);
if (s->kind == AVIS_NODE_STAGE_COPY) {
char oldBak[MAX_PATH];
snprintf(oldBak, sizeof(oldBak), "%s.old", s->output);
DeleteFileA(oldBak);
if (!CopyFileA(s->firstInput, s->output, FALSE)) {
MoveFileExA(s->output, oldBak, MOVEFILE_REPLACE_EXISTING);
if (!CopyFileA(s->firstInput, s->output, FALSE)) {
s->exitCode = (int)GetLastError();
s->status = AVIS_STEP_FAILED;
return 0;
}
}
s->exitCode = 0;
s->status = AVIS_STEP_OK;
return 1;
}
if (s->kind == AVIS_NODE_LINK_DLL || s->kind == AVIS_NODE_LINK_EXE) {
char oldBak[MAX_PATH];
snprintf(oldBak, sizeof(oldBak), "%s.old", s->output);
DeleteFileA(oldBak);
if (!DeleteFileA(s->output) && GetFileAttributesA(s->output) != INVALID_FILE_ATTRIBUTES) {
MoveFileExA(s->output, oldBak, MOVEFILE_REPLACE_EXISTING);
}
}
free(s->logOutput);
s->logOutput = NULL;
AvisMsvc_RunCaptured(s->commandLine, s->workDir[0] ? s->workDir : NULL, &s->logOutput, &ec);
s->exitCode = (int)ec;
s->status = (ec == 0) ? AVIS_STEP_OK : AVIS_STEP_FAILED;
return (ec == 0) ? 1 : 0;
}
AVIS_MSVC_API int AvisMsvc_ExecutePlan(AVIS_MSVC_PLAN planHandle)
{
MSVC_PLAN_OBJ* plan = (MSVC_PLAN_OBJ*)planHandle;
int i;
if (!plan) return 0;
for (i = 0; i < plan->stepCount; i++) {
if (!AvisMsvc_ExecuteStep(planHandle, i)) return 0;
}
return 1;
}
AVIS_MSVC_API int            AvisMsvc_PlanGetStepCount(AVIS_MSVC_PLAN plan)               { return plan ? ((MSVC_PLAN_OBJ*)plan)->stepCount : 0; }
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepId(AVIS_MSVC_PLAN plan, int i)           { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].id : ""; }
AVIS_MSVC_API AVIS_NODE_KIND AvisMsvc_PlanGetStepKind(AVIS_MSVC_PLAN plan, int i)         { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].kind : 0; }
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepOutput(AVIS_MSVC_PLAN plan, int i)       { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].output : ""; }
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepCommand(AVIS_MSVC_PLAN plan, int i)      { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].commandLine : ""; }
AVIS_MSVC_API int            AvisMsvc_PlanGetStepStatus(AVIS_MSVC_PLAN plan, int i)       { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].status : AVIS_STEP_FAILED; }
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepLog(AVIS_MSVC_PLAN plan, int i)          { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount && ((MSVC_PLAN_OBJ*)plan)->steps[i].logOutput) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].logOutput : ""; }
AVIS_MSVC_API int            AvisMsvc_PlanGetStepExitCode(AVIS_MSVC_PLAN plan, int i)     { return (plan && i >= 0 && i < ((MSVC_PLAN_OBJ*)plan)->stepCount) ? ((MSVC_PLAN_OBJ*)plan)->steps[i].exitCode : -1; }
AVIS_MSVC_API void AvisMsvc_FreePlan(AVIS_MSVC_PLAN planHandle)
{
MSVC_PLAN_OBJ* plan = (MSVC_PLAN_OBJ*)planHandle;
int i;
if (!plan) return;
for (i = 0; i < plan->stepCount; i++) {
free(plan->steps[i].commandLine);
free(plan->steps[i].logOutput);
}
free(plan->steps);
free(plan);
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
(void)hinstDLL;
(void)fdwReason;
(void)lpvReserved;
return TRUE;
}