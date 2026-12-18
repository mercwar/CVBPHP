#ifndef AVIS_EXPORTS
#define AVIS_EXPORTS
#endif

#include "avis.h"
#include <shellapi.h>
#include <shobjidl.h>
#include <propkey.h>
#include <stdio.h>
#include <wchar.h>

#pragma comment(lib, "user32.lib")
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

static HWINEVENTHOOK g_hWinEventHook = NULL;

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

static void SetPropStoreWideString(IPropertyStore* pps, REFPROPERTYKEY key, const wchar_t* value)
{
    PROPVARIANT pv;
    if (!pps || !value) {
        return;
    }

    PropVariantInit(&pv);
    pv.vt = VT_LPWSTR;
    pv.pwszVal = (LPWSTR)value;
    pps->lpVtbl->SetValue(pps, key, &pv);
}

static void BindTaskbarIconToWindow(HWND hwnd, HINSTANCE hIconInst)
{
    IPropertyStore* pps = NULL;
    wchar_t icoPath[MAX_PATH] = {0};
    wchar_t iconRes[MAX_PATH + 16] = {0};
    HICON hBig = NULL;
    HICON hSmall = NULL;
    const wchar_t* extDir = Avis_GetExtDir();

    if (!hwnd || !IsWindow(hwnd)) {
        return;
    }

    // Resolve <baseDir>\programs\assets\cvbphp.ico relative to extDir
    if (extDir && extDir[0] != L'\0') {
        wchar_t baseDir[MAX_PATH] = {0};
        wcsncpy_s(baseDir, MAX_PATH, extDir, _TRUNCATE);
        wchar_t* slash = wcsrchr(baseDir, L'\\');
        if (slash) {
            *slash = L'\0';
            _snwprintf_s(icoPath, MAX_PATH, _TRUNCATE, L"%s\\programs\\assets\\cvbphp.ico", baseDir);
        }
    }

    // 1. Load external cvbphp.ico if present, else fall back to embedded IDI_AVIS_APP (101)
    if (icoPath[0] != L'\0' && GetFileAttributesW(icoPath) != INVALID_FILE_ATTRIBUTES) {
        hBig = (HICON)LoadImageW(NULL, icoPath, IMAGE_ICON, 48, 48, LR_LOADFROMFILE);
        if (!hBig) {
            hBig = (HICON)LoadImageW(NULL, icoPath, IMAGE_ICON, 32, 32, LR_LOADFROMFILE);
        }
        hSmall = (HICON)LoadImageW(NULL, icoPath, IMAGE_ICON, 16, 16, LR_LOADFROMFILE);
        _snwprintf_s(iconRes, MAX_PATH + 16, _TRUNCATE, L"%s,0", icoPath);
    }

    if ((!hBig || !hSmall) && hIconInst) {
        wchar_t dllPath[MAX_PATH] = {0};
        if (!hBig) {
            hBig = (HICON)LoadImageW(
                hIconInst,
                MAKEINTRESOURCEW(IDI_AVIS_APP),
                IMAGE_ICON,
                GetSystemMetrics(SM_CXICON),
                GetSystemMetrics(SM_CYICON),
                LR_DEFAULTCOLOR
            );
        }
        if (!hSmall) {
            hSmall = (HICON)LoadImageW(
                hIconInst,
                MAKEINTRESOURCEW(IDI_AVIS_APP),
                IMAGE_ICON,
                GetSystemMetrics(SM_CXSMICON),
                GetSystemMetrics(SM_CYSMICON),
                LR_DEFAULTCOLOR
            );
        }
        if (iconRes[0] == L'\0' && GetModuleFileNameW((HMODULE)hIconInst, dllPath, MAX_PATH) > 0) {
            _snwprintf_s(iconRes, MAX_PATH + 16, _TRUNCATE, L"%s,-%d", dllPath, IDI_AVIS_APP);
        }
    }

    if (hBig) {
        SendMessageW(hwnd, WM_SETICON, ICON_BIG, (LPARAM)hBig);
        SetClassLongPtrW(hwnd, GCLP_HICON, (LONG_PTR)hBig);
    }
    if (hSmall) {
        SendMessageW(hwnd, WM_SETICON, ICON_SMALL, (LPARAM)hSmall);
        SetClassLongPtrW(hwnd, GCLP_HICONSM, (LONG_PTR)hSmall);
    }

    // 2. Bind AppUserModelID + RelaunchIconResource to this HWND so Windows 11 updates the taskbar
    CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);
    if (SUCCEEDED(SHGetPropertyStoreForWindow(hwnd, &IID_IPropertyStore, (void**)&pps)) && pps) {
        SetPropStoreWideString(pps, &PKEY_AppUserModel_ID, AVIS_APP_USER_MODEL_ID);

        if (iconRes[0] != L'\0') {
            SetPropStoreWideString(pps, &PKEY_AppUserModel_RelaunchIconResource, iconRes);
        }

        SetPropStoreWideString(pps, &PKEY_AppUserModel_RelaunchDisplayNameResource, L"CVBPHP IDE");

        pps->lpVtbl->Commit(pps);
        pps->lpVtbl->Release(pps);
    }
}

static void CALLBACK OnWindowShownEvent(
    HWINEVENTHOOK hWinEventHook,
    DWORD event,
    HWND hwnd,
    LONG idObject,
    LONG idChild,
    DWORD idEventThread,
    DWORD dwmsEventTime
)
{
    if (event != EVENT_OBJECT_SHOW || idObject != OBJID_WINDOW || idChild != CHILDID_SELF || !hwnd) {
        return;
    }

    LONG_PTR style   = GetWindowLongPtrW(hwnd, GWL_STYLE);
    LONG_PTR exStyle = GetWindowLongPtrW(hwnd, GWL_EXSTYLE);
    HWND owner       = GetWindow(hwnd, GW_OWNER);

    if ((style & WS_CHILD) != 0 || (exStyle & WS_EX_TOOLWINDOW) != 0) {
        return;
    }
    if (owner != NULL && (exStyle & WS_EX_APPWINDOW) == 0) {
        return;
    }

    HMODULE hSelf = GetSelfModuleHandle();
    BindTaskbarIconToWindow(hwnd, hSelf ? (HINSTANCE)hSelf : NULL);
}

static HINSTANCE ApplyAvisIconToHost(HWND hwnd, HINSTANCE fallbackHinst)
{
    HMODULE hSelf = GetSelfModuleHandle();
    HINSTANCE hIconInst = hSelf ? (HINSTANCE)hSelf : fallbackHinst;

    SetCurrentProcessExplicitAppUserModelID(AVIS_APP_USER_MODEL_ID);

    if (hwnd && hIconInst) {
        BindTaskbarIconToWindow(hwnd, hIconInst);
    }

    if (!g_hWinEventHook) {
        g_hWinEventHook = SetWinEventHook(
            EVENT_OBJECT_SHOW,
            EVENT_OBJECT_SHOW,
            NULL,
            OnWindowShownEvent,
            GetCurrentProcessId(),
            0,
            WINEVENT_OUTOFCONTEXT
        );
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

    if (g_hWinEventHook) {
        UnhookWinEvent(g_hWinEventHook);
        g_hWinEventHook = NULL;
    }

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
