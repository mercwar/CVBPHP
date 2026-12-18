#ifndef AVIS_EXPORTS
#define AVIS_EXPORTS
#endif

#include "avis.h"
#include <shellapi.h>
#include <shobjidl.h>
#include <propkey.h>
#include <propvarutil.h>
#include <stdio.h>
#include <wchar.h>

#pragma comment(lib, "shell32.lib")
#pragma comment(lib, "propsys.lib")
#pragma comment(lib, "ole32.lib")

#define IDI_AVIS_APP 101
#define AVIS_APP_USER_MODEL_ID L"Mercwar.CVBPHP.AVIS.Runtime"

typedef int (CALLBACK *PFN_AvisPhp_DispatchW)(
    HWND hwnd,
    HINSTANCE hinst,
    const wchar_t* extDir,
    const wchar_t* redistDir,
    LPWSTR cmdLine,
    int nCmdShow
);

static HMODULE GetSelfModuleHandle(void)
{
    HMODULE hSelf = NULL;
    GetModuleHandleExW(
        GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT,
        (LPCWSTR)&GetSelfModuleHandle,
        &hSelf
    );
    return hSelf;
}

static void BindTaskbarIdentityToWindow(HWND hwnd, const wchar_t* dllPath)
{
    IPropertyStore* pps = NULL;
    wchar_t iconRes[MAX_PATH + 16] = {0};

    if (!hwnd) {
        return;
    }

    CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);

    if (SUCCEEDED(SHGetPropertyStoreForWindow(hwnd, &IID_IPropertyStore, (void**)&pps)) && pps) {
        PROPVARIANT pv;

        if (SUCCEEDED(InitPropVariantFromString(AVIS_APP_USER_MODEL_ID, &pv))) {
            pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_ID, &pv);
            PropVariantClear(&pv);
        }

        if (dllPath && dllPath[0] != L'\0') {
            _snwprintf_s(iconRes, MAX_PATH + 16, _TRUNCATE, L"%s,-%d", dllPath, IDI_AVIS_APP);
            if (SUCCEEDED(InitPropVariantFromString(iconRes, &pv))) {
                pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_RelaunchIconResource, &pv);
                PropVariantClear(&pv);
            }
        }

        if (SUCCEEDED(InitPropVariantFromString(L"CVBPHP IDE", &pv))) {
            pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_RelaunchDisplayNameResource, &pv);
            PropVariantClear(&pv);
        }

        pps->lpVtbl->Commit(pps);
        pps->lpVtbl->Release(pps);
    }
}

static void ClearTaskbarIdentityFromWindow(HWND hwnd)
{
    IPropertyStore* pps = NULL;
    if (!hwnd) {
        return;
    }

    if (SUCCEEDED(SHGetPropertyStoreForWindow(hwnd, &IID_IPropertyStore, (void**)&pps)) && pps) {
        PROPVARIANT pvEmpty;
        PropVariantInit(&pvEmpty);
        pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_ID, &pvEmpty);
        pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_RelaunchIconResource, &pvEmpty);
        pps->lpVtbl->SetValue(pps, &PKEY_AppUserModel_RelaunchDisplayNameResource, &pvEmpty);
        pps->lpVtbl->Commit(pps);
        pps->lpVtbl->Release(pps);
    }
}

static HINSTANCE ApplyAvisIconToHost(HWND hwnd, HINSTANCE fallbackHinst)
{
    HMODULE hSelf = GetSelfModuleHandle();
    HINSTANCE hIconInst = hSelf ? (HINSTANCE)hSelf : fallbackHinst;
    wchar_t dllPath[MAX_PATH] = {0};

    // 1. Separate this rundll32.exe host process from Windows' generic DLL taskbar group
    SetCurrentProcessExplicitAppUserModelID(AVIS_APP_USER_MODEL_ID);

    if (hSelf) {
        GetModuleFileNameW(hSelf, dllPath, MAX_PATH);
    }

    // 2. Bind AppUserModelID + embedded Icon 101 to the rundll32 host HWND
    if (hwnd) {
        BindTaskbarIdentityToWindow(hwnd, dllPath);
    }

    if (hwnd && hIconInst) {
        HICON hBig = (HICON)LoadImageW(
            hIconInst,
            MAKEINTRESOURCEW(IDI_AVIS_APP),
            IMAGE_ICON,
            GetSystemMetrics(SM_CXICON),
            GetSystemMetrics(SM_CYICON),
            LR_DEFAULTCOLOR
        );
        HICON hSmall = (HICON)LoadImageW(
            hIconInst,
            MAKEINTRESOURCEW(IDI_AVIS_APP),
            IMAGE_ICON,
            GetSystemMetrics(SM_CXSMICON),
            GetSystemMetrics(SM_CYSMICON),
            LR_DEFAULTCOLOR
        );
        if (hBig) {
            SendMessageW(hwnd, WM_SETICON, ICON_BIG, (LPARAM)hBig);
            SetClassLongPtrW(hwnd, GCLP_HICON, (LONG_PTR)hBig);
        }
        if (hSmall) {
            SendMessageW(hwnd, WM_SETICON, ICON_SMALL, (LPARAM)hSmall);
            SetClassLongPtrW(hwnd, GCLP_HICONSM, (LONG_PTR)hSmall);
        }
    }

    return hIconInst;
}

AVIS_API const char* Avis_GetHostVersion(void)
{
    return "AVIS-Bootstrap-Loader/1.4 (Static avis_dll -> avis_php.dll)";
}

static void DispatchCommandLineW(HWND hwnd, HINSTANCE hinst, LPWSTR cmdW, int nCmdShow)
{
    wchar_t logPath[MAX_PATH] = {0};
    const wchar_t* extDir = Avis_GetExtDir();
    const wchar_t* redistDir = Avis_GetRedistDllDir();
    HMODULE hPhp = NULL;
    PFN_AvisPhp_DispatchW pfnDispatch = NULL;
    HINSTANCE hAvisInst = ApplyAvisIconToHost(hwnd, hinst);

    if (extDir[0] != L'\0') {
        _snwprintf_s(logPath, MAX_PATH, _TRUNCATE, L"%s\\dll_boot.log", extDir);
        DeleteFileW(logPath);
    }

    Avis_WriteBootLogW(L"[BOOT] Avis_EntryW -> initializing avis_dll loader");

    hPhp = Avis_LoadModuleW(L"avis_php.dll");
    if (!hPhp) {
        Avis_WriteBootLogW(L"[ERR] Failed to load avis_php.dll via avis_dll");
        MessageBoxW(
            hwnd,
            L"Failed to load avis_php.dll from ext\\ or ext\\redist\\dll\\.",
            L"AVIS Loader Error",
            MB_ICONERROR | MB_TOPMOST
        );
        ClearTaskbarIdentityFromWindow(hwnd);
        return;
    }

    pfnDispatch = (PFN_AvisPhp_DispatchW)Avis_GetModuleProc(hPhp, "AvisPhp_DispatchW");
    if (!pfnDispatch) {
        Avis_WriteBootLogW(L"[ERR] avis_php.dll missing export AvisPhp_DispatchW");
        MessageBoxW(
            hwnd,
            L"avis_php.dll is missing entry export AvisPhp_DispatchW.",
            L"AVIS Loader Error",
            MB_ICONERROR | MB_TOPMOST
        );
        Avis_UnloadModule(hPhp);
        ClearTaskbarIdentityFromWindow(hwnd);
        return;
    }

    Avis_WriteBootLogW(L"[HANDOFF] Forwarding double-click request to avis_php.dll");
    __try {
        pfnDispatch(hwnd, hAvisInst, extDir, redistDir, cmdW, nCmdShow);
    } __except (EXCEPTION_EXECUTE_HANDLER) {
        wchar_t err[256] = {0};
        _snwprintf_s(err, 256, _TRUNCATE, L"[CRASH] SEH 0x%08X inside avis_php.dll", GetExceptionCode());
        Avis_WriteBootLogW(err);
        MessageBoxW(hwnd, err, L"AVIS Runtime Exception", MB_ICONERROR | MB_TOPMOST);
    }

    ClearTaskbarIdentityFromWindow(hwnd);
    Avis_WriteBootLogW(L"[EXIT] Avis_EntryW complete");
}

AVIS_API void CALLBACK Avis_EntryW(HWND hwnd, HINSTANCE hinst, LPWSTR lpszCmdLine, int nCmdShow)
{
    wchar_t cmdW[4096] = {0};

    if (lpszCmdLine && lpszCmdLine[0] != L'\0') {
        wcsncpy_s(cmdW, 4096, lpszCmdLine, _TRUNCATE);
    }

    DispatchCommandLineW(hwnd, hinst, cmdW, nCmdShow);
}

AVIS_API void CALLBACK Avis_Entry(HWND hwnd, HINSTANCE hinst, LPSTR lpszCmdLine, int nCmdShow)
{
    wchar_t cmdW[4096] = {0};

    if (lpszCmdLine && lpszCmdLine[0] != L'\0') {
        MultiByteToWideChar(CP_UTF8, 0, lpszCmdLine, -1, cmdW, 4096);
    }

    DispatchCommandLineW(hwnd, hinst, cmdW, nCmdShow);
}
