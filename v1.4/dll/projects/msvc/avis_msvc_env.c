#ifndef AVIS_MSVC_EXPORTS
#define AVIS_MSVC_EXPORTS
#endif

#include "avis_msvc_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static char s_vsRoot[MAX_PATH]       = {0};
static char s_vcvars64Bat[MAX_PATH]  = {0};
static char s_clPath[MAX_PATH]       = "cl.exe";
static char s_linkPath[MAX_PATH]     = "link.exe";
static char s_libPath[MAX_PATH]      = "lib.exe";
static char s_rcPath[MAX_PATH]       = "rc.exe";
static char s_sdkIncDir[MAX_PATH]    = {0};

void StrBuf_Init(STR_BUF* sb, size_t initialCap)
{
    sb->cap = initialCap > 64 ? initialCap : 256;
    sb->data = (char*)malloc(sb->cap);
    sb->len = 0;
    if (sb->data) sb->data[0] = '\0';
}

void StrBuf_Append(STR_BUF* sb, const char* text)
{
    size_t addLen;
    if (!sb || !sb->data || !text) return;
    addLen = strlen(text);
    if (sb->len + addLen + 1 > sb->cap) {
        size_t newCap = (sb->cap * 2) + addLen + 256;
        char* next = (char*)realloc(sb->data, newCap);
        if (!next) return;
        sb->data = next;
        sb->cap = newCap;
    }
    memcpy(sb->data + sb->len, text, addLen + 1);
    sb->len += addLen;
}

char* StrBuf_Detach(STR_BUF* sb)
{
    char* res = sb->data;
    sb->data = NULL;
    sb->len = 0;
    sb->cap = 0;
    return res;
}

void StrList_Add(STR_LIST* list, const char* str)
{
    if (!list || !str || !*str) return;
    if (list->count == list->cap) {
        int newCap = list->cap ? list->cap * 2 : 8;
        char** next = (char**)realloc(list->items, (size_t)newCap * sizeof(char*));
        if (!next) return;
        list->items = next;
        list->cap = newCap;
    }
    list->items[list->count++] = _strdup(str);
}

void StrList_Free(STR_LIST* list)
{
    int i;
    if (!list) return;
    for (i = 0; i < list->count; i++) {
        free(list->items[i]);
    }
    free(list->items);
    list->items = NULL;
    list->count = 0;
    list->cap = 0;
}

static int ExecPipeRaw(const char* cmdLine, const char* workDir, char** outLog, DWORD* outExitCode)
{
    SECURITY_ATTRIBUTES sa;
    HANDLE hRead = NULL, hWrite = NULL;
    STARTUPINFOA si;
    PROCESS_INFORMATION pi;
    char cmdBuf[8192];
    STR_BUF sb;
    char chunk[2048];
    DWORD bytesRead = 0;
    DWORD exitCode = 1;

    if (outLog) *outLog = NULL;
    if (outExitCode) *outExitCode = 1;

    ZeroMemory(&sa, sizeof(sa));
    sa.nLength = sizeof(sa);
    sa.bInheritHandle = TRUE;

    if (!CreatePipe(&hRead, &hWrite, &sa, 0)) return 0;
    SetHandleInformation(hRead, HANDLE_FLAG_INHERIT, 0);

    ZeroMemory(&si, sizeof(si));
    si.cb = sizeof(si);
    si.dwFlags = STARTF_USESHOWWINDOW | STARTF_USESTDHANDLES;
    si.wShowWindow = SW_HIDE;
    si.hStdOutput = hWrite;
    si.hStdError = hWrite;
    ZeroMemory(&pi, sizeof(pi));

    strncpy_s(cmdBuf, sizeof(cmdBuf), cmdLine, _TRUNCATE);

    if (!CreateProcessA(NULL, cmdBuf, NULL, NULL, TRUE, CREATE_NO_WINDOW, NULL, workDir, &si, &pi)) {
        CloseHandle(hRead);
        CloseHandle(hWrite);
        return 0;
    }

    CloseHandle(hWrite);

    StrBuf_Init(&sb, 1024);
    while (ReadFile(hRead, chunk, sizeof(chunk) - 1, &bytesRead, NULL) && bytesRead > 0) {
        chunk[bytesRead] = '\0';
        StrBuf_Append(&sb, chunk);
    }

    WaitForSingleObject(pi.hProcess, INFINITE);
    GetExitCodeProcess(pi.hProcess, &exitCode);

    CloseHandle(hRead);
    CloseHandle(pi.hProcess);
    CloseHandle(pi.hThread);

    if (outExitCode) *outExitCode = exitCode;
    if (outLog) *outLog = StrBuf_Detach(&sb);
    else free(sb.data);

    return 1;
}

AVIS_MSVC_API int AvisMsvc_IsToolchainLoaded(void)
{
    char resolved[MAX_PATH] = {0};
    if (SearchPathA(NULL, s_clPath, NULL, MAX_PATH, resolved, NULL) > 0) {
        strncpy_s(s_clPath, sizeof(s_clPath), resolved, _TRUNCATE);
        if (SearchPathA(NULL, "link.exe", NULL, MAX_PATH, resolved, NULL) > 0) {
            strncpy_s(s_linkPath, sizeof(s_linkPath), resolved, _TRUNCATE);
        }
        if (SearchPathA(NULL, "lib.exe", NULL, MAX_PATH, resolved, NULL) > 0) {
            strncpy_s(s_libPath, sizeof(s_libPath), resolved, _TRUNCATE);
        }
        if (SearchPathA(NULL, "rc.exe", NULL, MAX_PATH, resolved, NULL) > 0) {
            strncpy_s(s_rcPath, sizeof(s_rcPath), resolved, _TRUNCATE);
        }
        return 1;
    }
    return 0;
}

AVIS_MSVC_API int AvisMsvc_IsToolchainInstalled(void)
{
    if (AvisMsvc_IsToolchainLoaded()) return 1;
    if (s_vcvars64Bat[0] && GetFileAttributesA(s_vcvars64Bat) != INVALID_FILE_ATTRIBUTES) return 1;
    if (s_clPath[0] && GetFileAttributesA(s_clPath) != INVALID_FILE_ATTRIBUTES) return 1;
    return 0;
}

AVIS_MSVC_API void AvisMsvc_SetToolchainRoots(
    const char* vsRoot,
    const char* vcvars64Bat,
    const char* msvcBinDir,
    const char* sdkIncludeDir,
    const char* sdkBinDir)
{
    if (vsRoot && *vsRoot) {
        strncpy_s(s_vsRoot, sizeof(s_vsRoot), vsRoot, _TRUNCATE);
    }
    if (vcvars64Bat && *vcvars64Bat) {
        strncpy_s(s_vcvars64Bat, sizeof(s_vcvars64Bat), vcvars64Bat, _TRUNCATE);
    }
    if (msvcBinDir && *msvcBinDir) {
        snprintf(s_clPath, sizeof(s_clPath), "%s\\cl.exe", msvcBinDir);
        snprintf(s_linkPath, sizeof(s_linkPath), "%s\\link.exe", msvcBinDir);
        snprintf(s_libPath, sizeof(s_libPath), "%s\\lib.exe", msvcBinDir);
    }
    if (sdkIncludeDir && *sdkIncludeDir) {
        strncpy_s(s_sdkIncDir, sizeof(s_sdkIncDir), sdkIncludeDir, _TRUNCATE);
    }
    if (sdkBinDir && *sdkBinDir) {
        snprintf(s_rcPath, sizeof(s_rcPath), "%s\\rc.exe", sdkBinDir);
    }
}

AVIS_MSVC_API void AvisMsvc_SetToolPaths(
    const char* clExe,
    const char* linkExe,
    const char* libExe,
    const char* rcExe)
{
    if (clExe && *clExe)     strncpy_s(s_clPath, sizeof(s_clPath), clExe, _TRUNCATE);
    if (linkExe && *linkExe) strncpy_s(s_linkPath, sizeof(s_linkPath), linkExe, _TRUNCATE);
    if (libExe && *libExe)   strncpy_s(s_libPath, sizeof(s_libPath), libExe, _TRUNCATE);
    if (rcExe && *rcExe)     strncpy_s(s_rcPath, sizeof(s_rcPath), rcExe, _TRUNCATE);
}

int AvisMsvc_RunCaptured(const char* cmdLine, const char* workDir, char** outLog, DWORD* outExitCode)
{
    char wrappedCmd[8192];

    if (AvisMsvc_IsToolchainLoaded()) {
        return ExecPipeRaw(cmdLine, workDir, outLog, outExitCode);
    }

    if (s_vcvars64Bat[0] && GetFileAttributesA(s_vcvars64Bat) != INVALID_FILE_ATTRIBUTES) {
        snprintf(wrappedCmd, sizeof(wrappedCmd), "cmd.exe /c \"call \"%s\" >nul 2>&1 && %s\"", s_vcvars64Bat, cmdLine);
        return ExecPipeRaw(wrappedCmd, workDir, outLog, outExitCode);
    }

    return ExecPipeRaw(cmdLine, workDir, outLog, outExitCode);
}

AVIS_MSVC_API const char* AvisMsvc_GetClPath(void)        { return s_clPath; }
AVIS_MSVC_API const char* AvisMsvc_GetLinkPath(void)      { return s_linkPath; }
AVIS_MSVC_API const char* AvisMsvc_GetLibPath(void)       { return s_libPath; }
AVIS_MSVC_API const char* AvisMsvc_GetRcPath(void)        { return s_rcPath; }
AVIS_MSVC_API const char* AvisMsvc_GetSdkIncludeDir(void) { return s_sdkIncDir; }
