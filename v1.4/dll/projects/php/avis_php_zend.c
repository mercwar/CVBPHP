#ifndef AVIS_PHP_EXPORTS
#define AVIS_PHP_EXPORTS
#endif

#include "avis_php.h"
#include "avis.h"

#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <wchar.h>

#pragma warning(push)
#pragma warning(disable : 4244 4267 4013)
#include "php.h"
#include "zend_API.h"
#pragma warning(pop)

#define AVIS_STREAM_CAP (1024 * 1024)
#define AVIS_CDATA_CAP  (4 * 1024 * 1024)

static char     g_streamBuf[AVIS_STREAM_CAP] = {0};
static size_t   g_streamLen                  = 0;
static uint8_t  g_cdataBuf[AVIS_CDATA_CAP]   = {0};
static uint32_t g_cdataLen                   = 0;

AVIS_PHP_API void AvisPhp_StreamClear(void)
{
    g_streamLen = 0;
    *g_streamBuf = '\0';
}

AVIS_PHP_API void AvisPhp_StreamAppendUtf8(const char* str, size_t len)
{
    size_t avail, copyLen;
    if (!str || len == 0) return;
    OutputDebugStringA(str);
    avail = (AVIS_STREAM_CAP - 1) - g_streamLen;
    if (avail == 0) return;
    copyLen = (len < avail) ? len : avail;
    memcpy(g_streamBuf + g_streamLen, str, copyLen);
    g_streamLen += copyLen;
    *(g_streamBuf + g_streamLen) = '\0';
}

AVIS_PHP_API size_t AvisPhp_StreamGetLength(void)
{
    return g_streamLen;
}

AVIS_PHP_API const char* AvisPhp_StreamGetBuffer(void)
{
    return g_streamBuf;
}

AVIS_PHP_API int AvisPhp_SetCData(const void* pData, uint32_t byteSize)
{
    if (!pData || byteSize == 0) {
        g_cdataLen = 0;
        return 1;
    }
    if (byteSize > AVIS_CDATA_CAP) byteSize = AVIS_CDATA_CAP;
    memcpy(g_cdataBuf, pData, byteSize);
    g_cdataLen = byteSize;
    return 1;
}

AVIS_PHP_API uint32_t AvisPhp_GetCData(void* outBuf, uint32_t maxBytes)
{
    uint32_t copyBytes;
    if (!outBuf || maxBytes == 0) return g_cdataLen;
    copyBytes = (g_cdataLen < maxBytes) ? g_cdataLen : maxBytes;
    memcpy(outBuf, g_cdataBuf, copyBytes);
    return copyBytes;
}

void AvisPhp_ReportErrorA(const char* title, const char* filePath, int lineNum, const char* message, const char* trace)
{
    typedef int (__stdcall *PFN_ShowReportA)(const char*, const char*, int, const char*, const char*);
    HMODULE hBox = Avis_LoadModuleW(L"avis_box.dll");
    if (hBox) {
        PFN_ShowReportA fn = (PFN_ShowReportA)Avis_GetModuleProc(hBox, "AvisBox_ShowReportA");
        if (fn) {
            __try {
                fn(title, filePath, lineNum, message, trace);
                return;
            } __except (EXCEPTION_EXECUTE_HANDLER) {
                Avis_WriteBootLogW(L"[CRASH] SEH inside avis_box.dll");
            }
        }
    }

    char fallback[4096];
    _snprintf_s(
        fallback, sizeof(fallback), _TRUNCATE,
        "File: %s (Line %d)\r\n\r\n%s\r\n\r\n%s",
        filePath ? filePath : "[unknown]",
        lineNum,
        message ? message : "",
        trace ? trace : ""
    );
    MessageBoxA(NULL, fallback, title ? title : "AVIS PHP Error", MB_ICONERROR | MB_TOPMOST);
}

/* --------------------------------------------------------------------------
 * Native Zend Functions (All DLL Loads Routed Through avis.dll -> avis_dll)
 * -------------------------------------------------------------------------- */
PHP_FUNCTION(avis_stream_write)
{
    char* str = NULL;
    size_t len = 0;
    if (zend_parse_parameters(ZEND_NUM_ARGS(), "s", &str, &len) == FAILURE) RETURN_THROWS();
    AvisPhp_StreamAppendUtf8(str, len);
    RETURN_LONG((zend_long)len);
}

PHP_FUNCTION(avis_set_cdata)
{
    char* data = NULL;
    size_t len = 0;
    if (zend_parse_parameters(ZEND_NUM_ARGS(), "s", &data, &len) == FAILURE) RETURN_THROWS();
    AvisPhp_SetCData(data, (uint32_t)len);
    RETURN_TRUE;
}

PHP_FUNCTION(avis_get_cdata)
{
    uint32_t sz;
    zend_string* out;
    ZEND_PARSE_PARAMETERS_NONE();
    sz = AvisPhp_GetCData(NULL, 0);
    if (sz == 0) RETURN_EMPTY_STRING();
    out = zend_string_alloc(sz, 0);
    AvisPhp_GetCData(ZSTR_VAL(out), sz);
    *(ZSTR_VAL(out) + sz) = '\0';
    RETURN_NEW_STR(out);
}

PHP_FUNCTION(avis_load_dll)
{
    char* nameUtf8 = NULL;
    size_t nameLen = 0;
    wchar_t nameW[MAX_PATH] = {0};
    HMODULE hMod;

    if (zend_parse_parameters(ZEND_NUM_ARGS(), "s", &nameUtf8, &nameLen) == FAILURE) RETURN_THROWS();
    MultiByteToWideChar(CP_UTF8, 0, nameUtf8, -1, nameW, MAX_PATH);
    hMod = Avis_LoadModuleW(nameW);
    RETURN_LONG((zend_long)(uintptr_t)hMod);
}

PHP_FUNCTION(avis_unload_dll)
{
    zend_long handle = 0;
    if (zend_parse_parameters(ZEND_NUM_ARGS(), "l", &handle) == FAILURE) RETURN_THROWS();
    RETURN_BOOL(Avis_UnloadModule((HMODULE)(uintptr_t)handle));
}

PHP_FUNCTION(avis_call_dll)
{
    zend_long handle = 0;
    char* procName = NULL;
    size_t procLen = 0;
    zval* a1 = NULL;
    zval* a2 = NULL;
    zval* a3 = NULL;
    zval* a4 = NULL;
    zval* a5 = NULL;
    zval* a6 = NULL;
    zval* a7 = NULL;
    zval* a8 = NULL;
    FARPROC fn;

    if (zend_parse_parameters(ZEND_NUM_ARGS(), "ls|zzzzzzzz",
            &handle, &procName, &procLen,
            &a1, &a2, &a3, &a4, &a5, &a6, &a7, &a8) == FAILURE) {
        RETURN_THROWS();
    }

    fn = Avis_GetModuleProc((HMODULE)(uintptr_t)handle, procName);
    if (!fn) {
        RETURN_FALSE;
    }

    int argc = ZEND_NUM_ARGS() - 2;
    uintptr_t p1 = 0, p2 = 0, p3 = 0, p4 = 0, p5 = 0, p6 = 0, p7 = 0, p8 = 0;
    if (argc >= 1 && a1) p1 = (Z_TYPE_P(a1) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a1) : (uintptr_t)zval_get_long(a1);
    if (argc >= 2 && a2) p2 = (Z_TYPE_P(a2) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a2) : (uintptr_t)zval_get_long(a2);
    if (argc >= 3 && a3) p3 = (Z_TYPE_P(a3) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a3) : (uintptr_t)zval_get_long(a3);
    if (argc >= 4 && a4) p4 = (Z_TYPE_P(a4) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a4) : (uintptr_t)zval_get_long(a4);
    if (argc >= 5 && a5) p5 = (Z_TYPE_P(a5) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a5) : (uintptr_t)zval_get_long(a5);
    if (argc >= 6 && a6) p6 = (Z_TYPE_P(a6) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a6) : (uintptr_t)zval_get_long(a6);
    if (argc >= 7 && a7) p7 = (Z_TYPE_P(a7) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a7) : (uintptr_t)zval_get_long(a7);
    if (argc >= 8 && a8) p8 = (Z_TYPE_P(a8) == IS_STRING) ? (uintptr_t)Z_STRVAL_P(a8) : (uintptr_t)zval_get_long(a8);

    typedef intptr_t (__cdecl *PFN_Call8)(
        uintptr_t, uintptr_t, uintptr_t, uintptr_t,
        uintptr_t, uintptr_t, uintptr_t, uintptr_t
    );
    intptr_t res = 0;
    __try {
        res = ((PFN_Call8)fn)(p1, p2, p3, p4, p5, p6, p7, p8);
    } __except (EXCEPTION_EXECUTE_HANDLER) {
        Avis_WriteBootLogW(L"[CRASH] SEH inside avis_call_dll");
        RETURN_FALSE;
    }
    RETURN_LONG((zend_long)res);
}


PHP_FUNCTION(avis_console_exec)
{
    char *mode = NULL, *path = NULL, *name = NULL, *ext = NULL;
    size_t mLen = 0, pLen = 0, nLen = 0, eLen = 0;
    HMODULE hCon;
    typedef int (__stdcall *PFN_DC_Execute)(const char*, const char*, const char*, const char*);

    if (zend_parse_parameters(ZEND_NUM_ARGS(), "ssss", &mode, &mLen, &path, &pLen, &name, &nLen, &ext, &eLen) == FAILURE) {
        RETURN_THROWS();
    }

    hCon = Avis_LoadModuleW(L"avis_console.dll");
    if (!hCon) RETURN_LONG(0);

    PFN_DC_Execute fn = (PFN_DC_Execute)Avis_GetModuleProc(hCon, "DC_Execute");
    if (!fn) RETURN_LONG(0);

    int rc = 0;
    __try {
        rc = fn(mode, path, name, ext);
    } __except (EXCEPTION_EXECUTE_HANDLER) {
        Avis_WriteBootLogW(L"[CRASH] SEH inside avis_console.dll DC_Execute");
        rc = 0;
    }
    RETURN_LONG((zend_long)rc);
}

ZEND_BEGIN_ARG_INFO_EX(arginfo_stream_write, 0, 0, 1)
    ZEND_ARG_INFO(0, data)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_INFO_EX(arginfo_set_cdata, 0, 0, 1)
    ZEND_ARG_INFO(0, rawBytes)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_INFO_EX(arginfo_get_cdata, 0, 0, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_INFO_EX(arginfo_load_dll, 0, 0, 1)
    ZEND_ARG_INFO(0, dllName)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_INFO_EX(arginfo_unload_dll, 0, 0, 1)
    ZEND_ARG_INFO(0, handle)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_INFO_EX(arginfo_call_dll, 0, 0, 2)
    ZEND_ARG_INFO(0, handle)
    ZEND_ARG_INFO(0, procName)
    ZEND_ARG_INFO(0, arg1)
    ZEND_ARG_INFO(0, arg2)
    ZEND_ARG_INFO(0, arg3)
    ZEND_ARG_INFO(0, arg4)
    ZEND_ARG_INFO(0, arg5)
    ZEND_ARG_INFO(0, arg6)
    ZEND_ARG_INFO(0, arg7)
    ZEND_ARG_INFO(0, arg8)
ZEND_END_ARG_INFO()


ZEND_BEGIN_ARG_INFO_EX(arginfo_console_exec, 0, 0, 4)
    ZEND_ARG_INFO(0, mode)
    ZEND_ARG_INFO(0, path)
    ZEND_ARG_INFO(0, name)
    ZEND_ARG_INFO(0, ext)
ZEND_END_ARG_INFO()

static const zend_function_entry g_avisPhpFunctions[] = {
    PHP_FE(avis_stream_write, arginfo_stream_write)
    PHP_FE(avis_set_cdata,    arginfo_set_cdata)
    PHP_FE(avis_get_cdata,    arginfo_get_cdata)
    PHP_FE(avis_load_dll,     arginfo_load_dll)
    PHP_FE(avis_unload_dll,   arginfo_unload_dll)
    PHP_FE(avis_call_dll,     arginfo_call_dll)
    PHP_FE(avis_console_exec, arginfo_console_exec)
    PHP_FE_END
};

zend_module_entry g_avisModuleEntry = {
    STANDARD_MODULE_HEADER,
    "avis",
    g_avisPhpFunctions,
    NULL,
    NULL,
    NULL,
    NULL,
    NULL,
    "1.4.0",
    STANDARD_MODULE_PROPERTIES
};
