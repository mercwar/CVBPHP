#ifndef AVIS_CHM_EXPORTS
#define AVIS_CHM_EXPORTS
#endif

#include "avis_chm_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

int AvisChm_RunProcessHidden(const char* cmdLine, const char* workDir)
{
    STARTUPINFOA si;
    PROCESS_INFORMATION pi;
    char cmdBuf[2048];
    DWORD exitCode = 1;

    ZeroMemory(&si, sizeof(si));
    si.cb = sizeof(si);
    si.dwFlags = STARTF_USESHOWWINDOW;
    si.wShowWindow = SW_HIDE;
    ZeroMemory(&pi, sizeof(pi));

    strncpy_s(cmdBuf, sizeof(cmdBuf), cmdLine, _TRUNCATE);

    if (!CreateProcessA(NULL, cmdBuf, NULL, NULL, FALSE, CREATE_NO_WINDOW, NULL, workDir, &si, &pi)) {
        return -1;
    }

    WaitForSingleObject(pi.hProcess, INFINITE);
    GetExitCodeProcess(pi.hProcess, &exitCode);
    CloseHandle(pi.hProcess);
    CloseHandle(pi.hThread);
    return (int)exitCode;
}

void AvisChm_ResolveCtagsPath(const char* userPath, char* outPath, size_t outSize)
{
    char modDir[MAX_PATH] = {0};
    HMODULE hSelf = NULL;

    if (userPath && *userPath && GetFileAttributesA(userPath) != INVALID_FILE_ATTRIBUTES) {
        strncpy_s(outPath, outSize, userPath, _TRUNCATE);
        return;
    }

    GetModuleHandleExA(
        GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT,
        (LPCSTR)&AvisChm_ResolveCtagsPath,
        &hSelf
    );
    if (hSelf && GetModuleFileNameA(hSelf, modDir, MAX_PATH) > 0) {
        char* slash = strrchr(modDir, '\\');
        if (slash) *slash = '\0';
        snprintf(outPath, outSize, "%s\\ctags.exe", modDir);
        if (GetFileAttributesA(outPath) != INVALID_FILE_ATTRIBUTES) return;
    }

    strncpy_s(outPath, outSize, "ctags.exe", _TRUNCATE);
}

void AvisChm_ResolveHhcPath(const char* userPath, char* outPath, size_t outSize)
{
    const char* candidates[] = {
        "C:\\Program Files (x86)\\HTML Help Workshop\\hhc.exe",
        "C:\\Program Files\\HTML Help Workshop\\hhc.exe",
        "hhc.exe"
    };
    int i;

    if (userPath && *userPath && GetFileAttributesA(userPath) != INVALID_FILE_ATTRIBUTES) {
        strncpy_s(outPath, outSize, userPath, _TRUNCATE);
        return;
    }

    for (i = 0; i < 3; i++) {
        if (GetFileAttributesA(candidates[i]) != INVALID_FILE_ATTRIBUTES) {
            strncpy_s(outPath, outSize, candidates[i], _TRUNCATE);
            return;
        }
    }
    strncpy_s(outPath, outSize, "hhc.exe", _TRUNCATE);
}

AVIS_CHM_API int AvisChm_ScrapeHeaders(
    const char* ctagsExePath,
    const char* headerDir,
    const char* outTagsJsonPath)
{
    char ctagsBin[MAX_PATH];
    char cmdLine[2048];
    int rc;

    if (!headerDir || !*headerDir || !outTagsJsonPath || !*outTagsJsonPath) {
        return 0;
    }

    AvisChm_ResolveCtagsPath(ctagsExePath, ctagsBin, sizeof(ctagsBin));

    snprintf(
        cmdLine,
        sizeof(cmdLine),
        "\"%s\" --output-format=json --fields=+nKSt --c-kinds=+pxstdefgm --extras=+q -f \"%s\" \"%s\\avis_*.h\"",
        ctagsBin,
        outTagsJsonPath,
        headerDir
    );

    rc = AvisChm_RunProcessHidden(cmdLine, headerDir);
    return (rc == 0 && GetFileAttributesA(outTagsJsonPath) != INVALID_FILE_ATTRIBUTES) ? 1 : 0;
}

AVIS_CHM_API int AvisChm_GenerateMsdnSite(
    const char* title,
    const char* headerDir,
    const char* tagsJsonPath,
    const char* outHtmlDir)
{
    return AvisChm_BuildMsdnHtmlFiles(title, headerDir, tagsJsonPath, outHtmlDir);
}

AVIS_CHM_API int AvisChm_CompileProject(
    const char* hhcExePath,
    const char* hhpFilePath)
{
    char hhcBin[MAX_PATH];
    char cmdLine[1024];
    int rc;

    if (!hhpFilePath || !*hhpFilePath) return 0;

    AvisChm_ResolveHhcPath(hhcExePath, hhcBin, sizeof(hhcBin));
    snprintf(cmdLine, sizeof(cmdLine), "\"%s\" \"%s\"", hhcBin, hhpFilePath);

    /* hhc.exe returns 1 on success and 0 on failure */
    rc = AvisChm_RunProcessHidden(cmdLine, NULL);
    return (rc == 1) ? 1 : 0;
}

AVIS_CHM_API int AvisChm_BuildApiReference(
    const char* title,
    const char* headerDir,
    const char* outWorkDir,
    const char* outChmPath)
{
    char tagsPath[MAX_PATH];
    char hhpPath[MAX_PATH];
    char builtChm[MAX_PATH];

    if (!headerDir || !outWorkDir || !outChmPath) return 0;

    CreateDirectoryA(outWorkDir, NULL);
    snprintf(tagsPath, sizeof(tagsPath), "%s\\tags.json", outWorkDir);
    snprintf(hhpPath, sizeof(hhpPath), "%s\\reference.hhp", outWorkDir);
    snprintf(builtChm, sizeof(builtChm), "%s\\avis_api_ref.chm", outWorkDir);

    if (!AvisChm_ScrapeHeaders(NULL, headerDir, tagsPath)) return 0;
    if (!AvisChm_GenerateMsdnSite(title, headerDir, tagsPath, outWorkDir)) return 0;
    if (!AvisChm_CompileProject(NULL, hhpPath)) return 0;

    return CopyFileA(builtChm, outChmPath, FALSE) ? 1 : 0;
}

AVIS_CHM_API int AvisChm_OpenHelp(
    HWND hwndParent,
    const char* chmFilePath,
    const char* topicPath)
{
    typedef HWND (WINAPI *PFN_HtmlHelpA)(HWND, LPCSTR, UINT, DWORD_PTR);
    HMODULE hHhctrl;
    PFN_HtmlHelpA pHtmlHelpA;
    char target[MAX_PATH * 2];

    if (!chmFilePath || !*chmFilePath) return 0;

    hHhctrl = LoadLibraryA("hhctrl.ocx");
    if (!hHhctrl) return 0;

    pHtmlHelpA = (PFN_HtmlHelpA)GetProcAddress(hHhctrl, "HtmlHelpA");
    if (!pHtmlHelpA) {
        FreeLibrary(hHhctrl);
        return 0;
    }

    if (topicPath && *topicPath) {
        snprintf(target, sizeof(target), "%s::/%s", chmFilePath, topicPath);
    } else {
        strncpy_s(target, sizeof(target), chmFilePath, _TRUNCATE);
    }

    /* HH_DISPLAY_TOPIC = 0x0000 */
    return (pHtmlHelpA(hwndParent, target, 0x0000, 0) != NULL) ? 1 : 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)hinstDLL;
    (void)fdwReason;
    (void)lpvReserved;
    return TRUE;
}