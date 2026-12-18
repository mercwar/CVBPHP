#ifndef AVIS_MSVC_H
#define AVIS_MSVC_H

#include <windows.h>

#ifdef AVIS_MSVC_EXPORTS
#define AVIS_MSVC_API __declspec(dllexport)
#else
#define AVIS_MSVC_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

typedef enum {
    AVIS_NODE_RESOURCE   = 1, /* rc.exe   (.rc  -> .res) */
    AVIS_NODE_COMPILE    = 2, /* cl.exe   (.c   -> .obj) */
    AVIS_NODE_IMPORT_LIB = 3, /* lib.exe  (.def -> .lib + .exp) */
    AVIS_NODE_LINK_DLL   = 4, /* link.exe (.obj -> .dll) */
    AVIS_NODE_LINK_EXE   = 5, /* link.exe (.obj -> .exe) */
    AVIS_NODE_STAGE_COPY = 6  /* copy     (src  -> redist) */
} AVIS_NODE_KIND;

typedef enum {
    AVIS_STEP_READY   = 0, /* Needs build/copy */
    AVIS_STEP_SKIPPED = 1, /* Output newer than all inputs */
    AVIS_STEP_OK      = 2, /* Executed successfully */
    AVIS_STEP_FAILED  = 3  /* Tool returned non-zero exit code */
} AVIS_STEP_STATUS;

typedef void* AVIS_MSVC_JOB;
typedef void* AVIS_MSVC_NODE;
typedef void* AVIS_MSVC_PLAN;

/* 1. Toolchain Binding (Zero Hardcoded Paths — CVBPHP Supplies Roots or Uses Loaded ENV) */
AVIS_MSVC_API int         AvisMsvc_IsToolchainLoaded(void);
AVIS_MSVC_API int         AvisMsvc_IsToolchainInstalled(void);
AVIS_MSVC_API void        AvisMsvc_SetToolchainRoots(
    const char* vsRoot,
    const char* vcvars64Bat,
    const char* msvcBinDir,
    const char* sdkIncludeDir,
    const char* sdkBinDir
);
AVIS_MSVC_API void        AvisMsvc_SetToolPaths(
    const char* clExe,
    const char* linkExe,
    const char* libExe,
    const char* rcExe
);
AVIS_MSVC_API const char* AvisMsvc_GetClPath(void);
AVIS_MSVC_API const char* AvisMsvc_GetLinkPath(void);
AVIS_MSVC_API const char* AvisMsvc_GetLibPath(void);
AVIS_MSVC_API const char* AvisMsvc_GetRcPath(void);
AVIS_MSVC_API const char* AvisMsvc_GetSdkIncludeDir(void);

/* 2. Construct MSVC Processing Job */
AVIS_MSVC_API AVIS_MSVC_JOB  AvisMsvc_CreateJob(const char* projectName, const char* rootDir, const char* redistDir);
AVIS_MSVC_API void           AvisMsvc_AddIncludeDir(AVIS_MSVC_JOB job, const char* dirPath);
AVIS_MSVC_API void           AvisMsvc_AddLibDir(AVIS_MSVC_JOB job, const char* dirPath);
AVIS_MSVC_API void           AvisMsvc_AddDefine(AVIS_MSVC_JOB job, const char* macroDef);
AVIS_MSVC_API void           AvisMsvc_FreeJob(AVIS_MSVC_JOB job);

/* 3. Add Individual File Nodes (Every Input/Output Gets Its Own Node) */
AVIS_MSVC_API AVIS_MSVC_NODE AvisMsvc_AddNode(AVIS_MSVC_JOB job, const char* nodeId, AVIS_NODE_KIND kind, const char* outputPath);
AVIS_MSVC_API void           AvisMsvc_NodeAddInput(AVIS_MSVC_NODE node, const char* inputPath);
AVIS_MSVC_API void           AvisMsvc_NodeAddFlag(AVIS_MSVC_NODE node, const char* flag);
AVIS_MSVC_API void           AvisMsvc_NodeAddSysLib(AVIS_MSVC_NODE node, const char* libName);
AVIS_MSVC_API void           AvisMsvc_NodeSetDefFile(AVIS_MSVC_NODE node, const char* defPath);
AVIS_MSVC_API void           AvisMsvc_NodeSetImportLib(AVIS_MSVC_NODE node, const char* impLibPath);

/* 4. Preprocess Job -> Generates Resolved Command Lines & Incremental Skip States */
AVIS_MSVC_API AVIS_MSVC_PLAN AvisMsvc_PreprocessJob(AVIS_MSVC_JOB job, int forceRebuild);
AVIS_MSVC_API int            AvisMsvc_PlanGetStepCount(AVIS_MSVC_PLAN plan);
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepId(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API AVIS_NODE_KIND AvisMsvc_PlanGetStepKind(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepOutput(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepCommand(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API int            AvisMsvc_PlanGetStepStatus(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API const char*    AvisMsvc_PlanGetStepLog(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API int            AvisMsvc_PlanGetStepExitCode(AVIS_MSVC_PLAN plan, int index);

/* 5. Execute Preprocessed Plan (All Steps or Single Step Index) */
AVIS_MSVC_API int            AvisMsvc_ExecuteStep(AVIS_MSVC_PLAN plan, int index);
AVIS_MSVC_API int            AvisMsvc_ExecutePlan(AVIS_MSVC_PLAN plan);
AVIS_MSVC_API void           AvisMsvc_FreePlan(AVIS_MSVC_PLAN plan);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_MSVC_H */
