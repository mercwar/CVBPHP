#ifndef AVIS_MSVCEX_EXPORTS
#define AVIS_MSVCEX_EXPORTS
#endif

#include "avis_msvcex_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <stdarg.h>
#include <string.h>

void AvisDbg_LogAppend(DBG_SESSION_OBJ* sess, const char* fmt, ...)
{
    char buf[1024];
    va_list args;
    size_t len;

    if (!sess || !fmt) return;

    va_start(args, fmt);
    vsnprintf(buf, sizeof(buf), fmt, args);
    va_end(args);

    len = strlen(buf);
    while (len > 0 && (buf[len - 1] == '\r' || buf[len - 1] == '\n')) {
        buf[--len] = '\0';
    }

    if (sess->logCount == sess->logCap) {
        int newCap = sess->logCap ? sess->logCap * 2 : 128;
        char** next = (char**)realloc(sess->logLines, (size_t)newCap * sizeof(char*));
        if (!next) return;
        sess->logLines = next;
        sess->logCap = newCap;
    }
    sess->logLines[sess->logCount++] = _strdup(buf);
}

void AvisDbg_ResolveLocation(
    DBG_SESSION_OBJ* sess,
    DWORD64 addr,
    char* outSym,
    size_t symSz,
    char* outFile,
    size_t fileSz,
    int* outLine)
{
    BYTE symBuffer[sizeof(SYMBOL_INFO) + 256];
    PSYMBOL_INFO pSym = (PSYMBOL_INFO)symBuffer;
    DWORD64 disp64 = 0;
    IMAGEHLP_LINE64 lineInfo;
    DWORD disp32 = 0;

    if (outSym && symSz > 0)   outSym[0] = '\0';
    if (outFile && fileSz > 0) outFile[0] = '\0';
    if (outLine)               *outLine = 0;

    if (!sess || !sess->hProcess || !sess->symbolsReady || addr == 0) return;

    ZeroMemory(symBuffer, sizeof(symBuffer));
    pSym->SizeOfStruct = sizeof(SYMBOL_INFO);
    pSym->MaxNameLen = 255;

    if (SymFromAddr(sess->hProcess, addr, &disp64, pSym)) {
        if (outSym && symSz > 0) {
            if (disp64 > 0) {
                snprintf(outSym, symSz, "%s+0x%llx", pSym->Name, (unsigned long long)disp64);
            } else {
                strncpy_s(outSym, symSz, pSym->Name, _TRUNCATE);
            }
        }
    } else if (outSym && symSz > 0) {
        snprintf(outSym, symSz, "0x%016llx", (unsigned long long)addr);
    }

    ZeroMemory(&lineInfo, sizeof(lineInfo));
    lineInfo.SizeOfStruct = sizeof(IMAGEHLP_LINE64);
    if (SymGetLineFromAddr64(sess->hProcess, addr, &disp32, &lineInfo)) {
        if (outFile && fileSz > 0 && lineInfo.FileName) {
            strncpy_s(outFile, fileSz, lineInfo.FileName, _TRUNCATE);
        }
        if (outLine) {
            *outLine = (int)lineInfo.LineNumber;
        }
    }
}

void AvisDbg_ReadRemoteDebugString(DBG_SESSION_OBJ* sess, const OUTPUT_DEBUG_STRING_INFO* info, char* outBuf, size_t outSz)
{
    SIZE_T bytesRead = 0;
    outBuf[0] = '\0';
    if (!sess || !sess->hProcess || !info || !info->lpDebugStringData || info->nDebugStringLength == 0) return;

    if (info->fUnicode) {
        WCHAR wbuf[512];
        SIZE_T toRead = (SIZE_T)info->nDebugStringLength * sizeof(WCHAR);
        if (toRead >= sizeof(wbuf)) toRead = sizeof(wbuf) - sizeof(WCHAR);
        ZeroMemory(wbuf, sizeof(wbuf));
        if (ReadProcessMemory(sess->hProcess, info->lpDebugStringData, wbuf, toRead, &bytesRead)) {
            WideCharToMultiByte(CP_UTF8, 0, wbuf, -1, outBuf, (int)outSz, NULL, NULL);
        }
    } else {
        SIZE_T toRead = (SIZE_T)info->nDebugStringLength;
        if (toRead >= outSz) toRead = outSz - 1;
        if (ReadProcessMemory(sess->hProcess, info->lpDebugStringData, outBuf, toRead, &bytesRead)) {
            outBuf[bytesRead] = '\0';
        }
    }
}

AVIS_MSVCEX_API int AvisDbg_GetLogCount(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    return sess ? sess->logCount : 0;
}

AVIS_MSVCEX_API const char* AvisDbg_GetLogLine(AVIS_DBG_SESSION session, int index)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    if (!sess || index < 0 || index >= sess->logCount) return "";
    return sess->logLines[index] ? sess->logLines[index] : "";
}

AVIS_MSVCEX_API void AvisDbg_ClearLog(AVIS_DBG_SESSION session)
{
    DBG_SESSION_OBJ* sess = (DBG_SESSION_OBJ*)session;
    int i;
    if (!sess) return;
    for (i = 0; i < sess->logCount; i++) {
        free(sess->logLines[i]);
    }
    free(sess->logLines);
    sess->logLines = NULL;
    sess->logCount = 0;
    sess->logCap = 0;
}
