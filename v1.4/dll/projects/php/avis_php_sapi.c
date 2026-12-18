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
#include "php_main.h"
#include "php_variables.h"
#include "SAPI.h"
#include "zend_API.h"
#include "zend_compile.h"
#include "zend_execute.h"
#include "zend_exceptions.h"
#include "zend_signal.h"
#ifdef ZTS
#include "TSRM.h"
#endif
#pragma warning(pop)

extern zend_module_entry g_avisModuleEntry;
extern void AvisPhp_ReportErrorA(const char* title, const char* filePath, int lineNum, const char* message, const char* trace);

static char g_iniEntries[1024] = {0};
static int  g_sapiStarted      = 0;
static int  g_tsrmStarted      = 0;
static int  g_didShowZendError = 0;

static void (*g_origZendErrorCb)(int type, zend_string* error_filename, const uint32_t error_lineno, zend_string* message) = NULL;

int AvisPhp_DidShowZendError(void)
{
    return g_didShowZendError;
}

static int AvisSapi_Startup(sapi_module_struct* sapi_module)
{
    return php_module_startup(sapi_module, &g_avisModuleEntry);
}

static size_t AvisSapi_UbWrite(const char* str, size_t strLen)
{
    AvisPhp_StreamAppendUtf8(str, strLen);
    return strLen;
}

static void AvisSapi_Flush(void* server_context)
{
    (void)server_context;
}

static void AvisSapi_SendHeader(sapi_header_struct* sapi_header, void* server_context)
{
    (void)sapi_header; (void)server_context;
}

static char* AvisSapi_ReadCookies(void)
{
    return NULL;
}

static void AvisSapi_RegisterVariables(zval* track_vars_array)
{
    php_import_environment_variables(track_vars_array);
}

static void AvisSapi_LogMessage(const char* message, int syslogType)
{
    (void)syslogType;
    if (message) {
        AvisPhp_StreamAppendUtf8("[PHP] ", 6);
        AvisPhp_StreamAppendUtf8(message, strlen(message));
        AvisPhp_StreamAppendUtf8("\n", 1);
    }
}

static sapi_module_struct g_avisSapiModule = {
    "avis",                         /* name */
    "AVIS PHP 8 Embedded SAPI",     /* pretty_name */
    AvisSapi_Startup,               /* startup */
    php_module_shutdown_wrapper,    /* shutdown */
    NULL,                           /* activate */
    NULL,                           /* deactivate */
    AvisSapi_UbWrite,               /* ub_write */
    AvisSapi_Flush,                 /* flush */
    NULL,                           /* get_stat */
    NULL,                           /* getenv */
    php_error,                      /* sapi_error */
    NULL,                           /* header_handler */
    NULL,                           /* send_headers */
    AvisSapi_SendHeader,            /* send_header */
    NULL,                           /* read_post */
    AvisSapi_ReadCookies,           /* read_cookies */
    AvisSapi_RegisterVariables,     /* register_server_variables */
    AvisSapi_LogMessage,            /* log_message */
    NULL,                           /* get_request_time */
    NULL,                           /* terminate_process */
    STANDARD_SAPI_MODULE_PROPERTIES
};

static void OnZendError(int type, zend_string* error_filename, const uint32_t error_lineno, zend_string* message)
{
    int isError = (type & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR)) != 0;
    if (isError) {
        const char* fileStr = error_filename ? ZSTR_VAL(error_filename) : "[unknown]";
        const char* msgStr  = message ? ZSTR_VAL(message) : "PHP Error";
        g_didShowZendError = 1;
        AvisPhp_ReportErrorA("AVIS PHP Error", fileStr, (int)error_lineno, msgStr, "");
    }
    if (g_origZendErrorCb) {
        g_origZendErrorCb(type, error_filename, error_lineno, message);
    }
}

static void SlashesToForward(char* str)
{
    for (; str && *str; str++) {
        if (*str == (char)92) {
            *str = '/';
        }
    }
}

AVIS_PHP_API int AvisPhp_RunEngine(int mode, const wchar_t* inFileW, const wchar_t* outFileW)
{
    const wchar_t* redistDir = Avis_GetRedistDllDir();
    char redistUtf8[MAX_PATH * 3] = {0};
    char extIniUtf8[MAX_PATH * 3] = {0};
    char scriptUtf8[MAX_PATH * 3] = {0};
    char* argv[2];
    int ok = 0;

    (void)outFileW;
    g_didShowZendError = 0;

    if (!inFileW || !*inFileW) return 0;

    SetCurrentDirectoryW(redistDir);
    WideCharToMultiByte(CP_UTF8, 0, redistDir, -1, redistUtf8, sizeof(redistUtf8), NULL, NULL);
    WideCharToMultiByte(CP_UTF8, 0, inFileW,   -1, scriptUtf8, sizeof(scriptUtf8), NULL, NULL);

    strncpy_s(extIniUtf8, sizeof(extIniUtf8), redistUtf8, _TRUNCATE);
    SlashesToForward(extIniUtf8);

    _snprintf_s(
        g_iniEntries, sizeof(g_iniEntries), _TRUNCATE,
        "html_errors=0\n"
        "register_argc_argv=1\n"
        "implicit_flush=1\n"
        "output_buffering=0\n"
        "max_execution_time=0\n"
        "max_input_time=-1\n"
        "extension_dir='%s'\n",
        extIniUtf8
    );

    _putenv_s("PHPRC", redistUtf8);

    *argv = "avis";
    *(argv + 1) = scriptUtf8;

    __try {
        Avis_WriteBootLogW(L"[SAPI] 1. php_tsrm_startup");
#ifdef ZTS
        if (!g_tsrmStarted) {
            php_tsrm_startup();
            g_tsrmStarted = 1;
        }
#endif
        Avis_WriteBootLogW(L"[SAPI] 2. zend_signal_startup");
        zend_signal_startup();

        g_avisSapiModule.php_ini_ignore     = 0;
        g_avisSapiModule.php_ini_ignore_cwd = 0;
        g_avisSapiModule.ini_entries        = g_iniEntries;

        Avis_WriteBootLogW(L"[SAPI] 3. sapi_startup");
        sapi_startup(&g_avisSapiModule);

        Avis_WriteBootLogW(L"[SAPI] 4. php_module_startup");
        if (g_avisSapiModule.startup(&g_avisSapiModule) == FAILURE) {
            Avis_WriteBootLogW(L"[ERR] g_avisSapiModule.startup failed");
            AvisPhp_ReportErrorA("AVIS PHP Startup Error", scriptUtf8, 0, "PHP module startup failed.", "Check dll_boot.log");
            sapi_shutdown();
            return 0;
        }

        SG(options) |= SAPI_OPTION_NO_CHDIR;
        SG(request_info).argc = 2;
        SG(request_info).argv = argv;
        SG(request_info).path_translated = scriptUtf8;

        Avis_WriteBootLogW(L"[SAPI] 5. php_request_startup");
        if (php_request_startup() == FAILURE) {
            Avis_WriteBootLogW(L"[ERR] php_request_startup failed");
            php_module_shutdown();
            sapi_shutdown();
            return 0;
        }

        g_sapiStarted = 1;
        Avis_WriteBootLogW(L"[SAPI] 6. PHP 8 request started OK");

        if (!g_origZendErrorCb) g_origZendErrorCb = zend_error_cb;
        zend_error_cb = OnZendError;

        if (mode == 1) {
            const char* evalCode =
                "if (!function_exists('opcache_compile_file')) { echo 'OPcache disabled'; exit(1); }\n"
                "$ok = opcache_compile_file($_SERVER['argv'][1]);\n"
                "if (!$ok) { echo 'opcache_compile_file failed'; exit(1); }\n";
            zend_first_try {
                ok = (zend_eval_string(evalCode, NULL, "AVIS_Compiler") == SUCCESS) ? 1 : 0;
            } zend_catch {
                ok = 0;
            } zend_end_try();
        } else {
            Avis_WriteBootLogW(L"[EXEC] 7. php_execute_script");
            zend_first_try {
                zend_file_handle fh;
                memset(&fh, 0, sizeof(fh));
                zend_stream_init_filename(&fh, scriptUtf8);
                ok = php_execute_script(&fh);
                zend_destroy_file_handle(&fh);
            } zend_catch {
                Avis_WriteBootLogW(L"[EXEC] zend_catch");
                ok = 0;
            } zend_end_try();
        }

        if (g_origZendErrorCb) {
            zend_error_cb = g_origZendErrorCb;
            g_origZendErrorCb = NULL;
        }

        Avis_WriteBootLogW(L"[SHUTDOWN] 8. php_request_shutdown");
        php_request_shutdown(NULL);
        php_module_shutdown();
        sapi_shutdown();
        g_sapiStarted = 0;
        Avis_WriteBootLogW(L"[SHUTDOWN] 9. PHP 8 shutdown complete");
    } __except (EXCEPTION_EXECUTE_HANDLER) {
        DWORD code = GetExceptionCode();
        wchar_t errW[256] = {0};
        char errA[256]    = {0};
        _snwprintf_s(errW, 256, _TRUNCATE, L"[CRASH] SEH 0x%08X in AvisPhp_RunEngine", code);
        _snprintf_s(errA, sizeof(errA), _TRUNCATE, "SEH 0x%08X inside PHP 8 SAPI engine.", code);
        Avis_WriteBootLogW(errW);
        AvisPhp_ReportErrorA("AVIS PHP Exception", scriptUtf8, 0, errA, AvisPhp_StreamGetBuffer());
        ok = 0;
    }

    return ok ? 1 : 0;
}
