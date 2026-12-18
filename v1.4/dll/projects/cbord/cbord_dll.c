#include "cbord_table.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <ctype.h>

__declspec(dllexport) const CBORD_FUNC_INFO* Cbord_LookupFunc(const char* name)
{
    return CbFuncs_Find(name);
}

__declspec(dllexport) const CBORD_CONST_INFO* Cbord_LookupConst(const char* name)
{
    return CbConsts_Find(name);
}

__declspec(dllexport) const CBORD_TYPE_INFO* Cbord_LookupType(const char* name)
{
    return CbTypes_Find(name);
}

__declspec(dllexport) intptr_t Cbord_Invoke(const char* funcName, uintptr_t a1, uintptr_t a2, uintptr_t a3, uintptr_t a4)
{
    typedef intptr_t (__stdcall *PFN_WinCall4)(uintptr_t, uintptr_t, uintptr_t, uintptr_t);
    FARPROC fn = CbFuncs_ResolveProc(funcName);
    if (!fn) return 0;
    return ((PFN_WinCall4)fn)(a1, a2, a3, a4);
}

static uintptr_t ParseArgToken(char* tok, char** strPool, int* strCount)
{
    size_t len;
    while (*tok && isspace((unsigned char)*tok)) tok++;
    len = strlen(tok);
    while (len > 0 && isspace((unsigned char)tok[len - 1])) tok[--len] = '\0';

    if (len >= 2 && tok[0] == '"' && tok[len - 1] == '"') {
        tok[len - 1] = '\0';
        strPool[*strCount] = tok + 1;
        return (uintptr_t)strPool[(*strCount)++];
    }
    return (uintptr_t)_strtoi64(tok, NULL, 0);
}

static int ExecuteCommandExpr(const char* cmdLine)
{
    char buf[1024];
    char* lparen;
    char* rparen;
    char* funcName;
    uintptr_t args[8] = {0};
    char* strPool[8]  = {0};
    int argc = 0;
    int strCount = 0;
    FARPROC fn;
    typedef intptr_t (__stdcall *PFN_WinCall8)(
        uintptr_t, uintptr_t, uintptr_t, uintptr_t,
        uintptr_t, uintptr_t, uintptr_t, uintptr_t
    );

    if (!cmdLine) return 0;
    strncpy_s(buf, sizeof(buf), cmdLine, _TRUNCATE);

    lparen = strchr(buf, '(');
    rparen = strrchr(buf, ')');
    if (!lparen || !rparen || rparen <= lparen) return 0;

    *lparen = '\0';
    *rparen = '\0';
    funcName = buf;
    while (*funcName && isspace((unsigned char)*funcName)) funcName++;

    fn = CbFuncs_ResolveProc(funcName);
    if (!fn) return 0;

    char* p = lparen + 1;
    while (*p && argc < 8) {
        char* next = NULL;
        int inQuotes = 0;
        char* scan;
        for (scan = p; *scan; scan++) {
            if (*scan == '"') inQuotes = !inQuotes;
            else if (*scan == ',' && !inQuotes) {
                *scan = '\0';
                next = scan + 1;
                break;
            }
        }
        args[argc++] = ParseArgToken(p, strPool, &strCount);
        if (!next) break;
        p = next;
    }

    ((PFN_WinCall8)fn)(args[0], args[1], args[2], args[3], args[4], args[5], args[6], args[7]);
    return 1;
}

__declspec(dllexport) void CALLBACK API(HWND hwnd, HINSTANCE hinst, LPSTR lpszCmdLine, int nCmdShow)
{
    char msg[256];
    (void)hwnd; (void)hinst; (void)nCmdShow;

    if (lpszCmdLine && *lpszCmdLine && ExecuteCommandExpr(lpszCmdLine)) {
        return;
    }

    snprintf(msg, sizeof(msg),
        "CBORD x64 Full Windows.h Router Active\nFunctions: %d\nConstants: %d\nTypes: %d",
        CbFuncs_GetCount(), CbConsts_GetCount(), CbTypes_GetCount());
    MessageBoxA(NULL, msg, "CBORD Win32 Registry", MB_ICONINFORMATION);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)hinstDLL; (void)fdwReason; (void)lpvReserved;
    return TRUE;
}
