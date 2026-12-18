#ifndef AVIS_PHP_EXPORTS
#define AVIS_PHP_EXPORTS
#endif

#include "avis_php.h"
#include "avis.h"
#include <objbase.h>
#include <shellapi.h>
#include <stdio.h>
#include <wchar.h>

extern int  AvisPhp_DidShowZendError(void);
extern void AvisPhp_ReportErrorA(const char* title, const char* filePath, int lineNum, const char* message, const char* trace);

static void CleanArgW(wchar_t* str)
{
    wchar_t* p;
    size_t len;
    if (!str) return;
    p = str;
    while (*p == L' ' || *p == L'\t' || *p == L'"') p++;
    if (p != str) wmemmove(str, p, wcslen(p) + 1);
    len = wcslen(str);
    while (len > 0 && (*(str + len - 1) == L' ' || *(str + len - 1) == L'\t' || *(str + len - 1) == L'"' || *(str + len - 1) == L'\r' || *(str + len - 1) == L'\n')) {
        *(str + (--len)) = L'\0';
    }
}

static void ParseArgsW(LPWSTR cmdLine, int* outMode, wchar_t* outIn, wchar_t* outOut)
{
    int argc = 0;
    LPWSTR* argv = CommandLineToArgvW(cmdLine ? cmdLine : L"", &argc);

    *outMode = 0;
    *outIn   = L'\0';
    *outOut  = L'\0';

    if (argv) {
        int i;
        for (i = 0; i < argc; i++) {
            LPWSTR tok = *(argv + i);
            wchar_t cand[MAX_PATH] = {0};
            size_t len;

            if (_wcsicmp(tok, L"-c") == 0 && (i + 1) < argc) {
                *outMode = 1;
                i++;
                wcsncpy_s(outIn, MAX_PATH, *(argv + i), _TRUNCATE);
                CleanArgW(outIn);
                continue;
            }
            if (_wcsicmp(tok, L"-o") == 0 && (i + 1) < argc) {
                i++;
                wcsncpy_s(outOut, MAX_PATH, *(argv + i), _TRUNCATE);
                CleanArgW(outOut);
                continue;
            }
            if (_wcsicmp(tok, L"-e") == 0 && (i + 1) < argc) {
                *outMode = 2;
                i++;
                wcsncpy_s(outIn, MAX_PATH, *(argv + i), _TRUNCATE);
                CleanArgW(outIn);
                continue;
            }

            if (wcsstr(tok, L"rundll32") != NULL || wcschr(tok, L',') != NULL) {
                continue;
            }

            if (*outIn == L'\0') {
                wcsncpy_s(cand, MAX_PATH, tok, _TRUNCATE);
                CleanArgW(cand);
                len = wcslen(cand);
                if (len > 4 && _wcsicmp(cand + len - 4, L".bin") == 0) {
                    *outMode = 2;
                    wcsncpy_s(outIn, MAX_PATH, cand, _TRUNCATE);
                } else if ((len > 5 && _wcsicmp(cand + len - 5, L".avis") == 0) ||
                           (len > 4 && _wcsicmp(cand + len - 4, L".php")  == 0)) {
                    wcsncpy_s(outIn, MAX_PATH, cand, _TRUNCATE);
                }
            }
        }
        LocalFree(argv);
    }

    if (*outIn == L'\0') {
        _snwprintf_s(outIn, MAX_PATH, _TRUNCATE, L"%s\\..\\main.avis", Avis_GetExtDir());
    }
    if (*outMode == 1 && *outOut == L'\0') {
        _snwprintf_s(outOut, MAX_PATH, _TRUNCATE, L"%s.bin", outIn);
    }
}

AVIS_PHP_API int CALLBACK AvisPhp_DispatchW(
    HWND hwnd,
    HINSTANCE hinst,
    const wchar_t* extDir,
    const wchar_t* redistDir,
    LPWSTR cmdLine,
    int nCmdShow)
{
    int mode = 0;
    wchar_t inFileW[MAX_PATH]  = {0};
    wchar_t outFileW[MAX_PATH] = {0};
    char inFileA[MAX_PATH]     = {0};
    HRESULT hrCom;
    int ok;

    (void)hwnd; (void)hinst; (void)extDir; (void)redistDir; (void)nCmdShow;

    hrCom = OleInitialize(NULL);
    AvisPhp_StreamClear();

    Avis_WriteBootLogW(L"[PHP] Raw cmdLine:");
    Avis_WriteBootLogW(cmdLine ? cmdLine : L"(null)");

    ParseArgsW(cmdLine, &mode, inFileW, outFileW);
    WideCharToMultiByte(CP_UTF8, 0, inFileW, -1, inFileA, MAX_PATH, NULL, NULL);

    Avis_WriteBootLogW(L"[PHP] AvisPhp_DispatchW target:");
    Avis_WriteBootLogW(inFileW);

    if (GetFileAttributesW(inFileW) == INVALID_FILE_ATTRIBUTES) {
        Avis_WriteBootLogW(L"[ERR] Target script not found");
        AvisPhp_ReportErrorA("AVIS File Not Found", inFileA, 0, "The requested .avis or .php file does not exist.", "");
        if (SUCCEEDED(hrCom)) OleUninitialize();
        return 0;
    }

    ok = AvisPhp_RunEngine(mode, inFileW, outFileW);

    if (!ok && !AvisPhp_DidShowZendError() && AvisPhp_StreamGetLength() > 0) {
        AvisPhp_ReportErrorA("AVIS PHP Runtime Error", inFileA, 0, AvisPhp_StreamGetBuffer(), "");
    }

    if (SUCCEEDED(hrCom)) OleUninitialize();
    return ok;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)hinstDLL; (void)fdwReason; (void)lpvReserved;
    return TRUE;
}
