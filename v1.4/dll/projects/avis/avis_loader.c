#ifndef AVIS_EXPORTS
#define AVIS_EXPORTS
#endif

#include "avis.h"
#include "avis_dll.h"
#include <stdio.h>
#include <wchar.h>

static HINSTANCE g_hAvisInst            = NULL;
static wchar_t   g_extDir[MAX_PATH]     = {0};
static wchar_t   g_redistDir[MAX_PATH]  = {0};
static int       g_loaderReady          = 0;

static void InitDirectories(void)
{
    HMODULE hSelf = NULL;
    if (g_extDir[0] != L'\0') return;

    if (GetModuleHandleExW(
            GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT,
            (LPCWSTR)&InitDirectories,
            &hSelf) && hSelf) {
        GetModuleFileNameW(hSelf, g_extDir, MAX_PATH);
        wchar_t* slash = wcsrchr(g_extDir, L'\\');
        if (slash) *slash = L'\0';
    }

    if (g_extDir[0] != L'\0') {
        _snwprintf_s(g_redistDir, MAX_PATH, _TRUNCATE, L"%s\\redist\\dll", g_extDir);
    }
}

static void EnsureLoaderReady(void)
{
    HMODULE hK32;
    typedef DLL_DIRECTORY_COOKIE (WINAPI *PFN_AddDllDirectory)(PCWSTR);
    PFN_AddDllDirectory pAddDllDir = NULL;

    if (g_loaderReady) return;
    InitDirectories();

    if (g_extDir[0] != L'\0') {
        SetDllDirectoryW(g_extDir);
    }

    hK32 = GetModuleHandleW(L"kernel32.dll");
    if (hK32) {
        pAddDllDir = (PFN_AddDllDirectory)GetProcAddress(hK32, "AddDllDirectory");
        if (pAddDllDir) {
            if (g_extDir[0] != L'\0')    pAddDllDir(g_extDir);
            if (g_redistDir[0] != L'\0') pAddDllDir(g_redistDir);
        }
    }

    g_loaderReady = 1;
}

AVIS_API const wchar_t* Avis_GetExtDir(void)
{
    InitDirectories();
    return g_extDir;
}

AVIS_API const wchar_t* Avis_GetRedistDllDir(void)
{
    InitDirectories();
    return g_redistDir;
}

AVIS_API void Avis_WriteBootLogW(const wchar_t* text)
{
    wchar_t logPath[MAX_PATH] = {0};
    HANDLE hFile;

    if (!text) return;
    InitDirectories();
    if (g_extDir[0] == L'\0') return;

    _snwprintf_s(logPath, MAX_PATH, _TRUNCATE, L"%s\\dll_boot.log", g_extDir);
    hFile = CreateFileW(
        logPath,
        FILE_APPEND_DATA,
        FILE_SHARE_READ | FILE_SHARE_WRITE,
        NULL,
        OPEN_ALWAYS,
        FILE_ATTRIBUTE_NORMAL | FILE_FLAG_WRITE_THROUGH,
        NULL
    );
    if (hFile != INVALID_HANDLE_VALUE) {
        char buf[2048] = {0};
        int len = WideCharToMultiByte(CP_UTF8, 0, text, -1, buf, sizeof(buf) - 3, NULL, NULL);
        if (len > 1) {
            DWORD wr = 0;
            buf[len - 1] = '\r';
            buf[len]     = '\n';
            WriteFile(hFile, buf, (DWORD)(len + 1), &wr, NULL);
            FlushFileBuffers(hFile);
        }
        CloseHandle(hFile);
    }
}

AVIS_API HMODULE Avis_LoadModuleW(const wchar_t* moduleNameOrPath)
{
    EnsureLoaderReady();
    return (HMODULE)(uintptr_t)AvisDll_LoadW(moduleNameOrPath);
}

AVIS_API FARPROC Avis_GetModuleProc(HMODULE hMod, const char* procName)
{
    EnsureLoaderReady();
    return (FARPROC)(uintptr_t)AvisDll_GetProc((uint64_t)(uintptr_t)hMod, procName);
}

AVIS_API int Avis_UnloadModule(HMODULE hMod)
{
    if (!hMod) return 0;
    return FreeLibrary(hMod) ? 1 : 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        g_hAvisInst = hinstDLL;
        DisableThreadLibraryCalls(hinstDLL);
        InitDirectories();
    }
    return TRUE;
}
