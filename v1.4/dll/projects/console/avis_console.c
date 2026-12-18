#define AVIS_CONSOLE_EXPORTS
#include <windows.h>
#include <stdio.h>
#include <string.h>
#include "avis_console.h"

#define CON_RING_CAP 262144

static HANDLE           g_hChildStdInWr  = NULL;
static HANDLE           g_hChildStdOutRd = NULL;
static HANDLE           g_hCmdProcess    = NULL;
static DWORD            g_dwCmdPid       = 0;
static HWND             g_hwndAttached   = NULL;
static int              g_cdataPort      = 0;
static HANDLE           g_hReaderThread  = NULL;
static volatile LONG    g_running        = 0;

static CRITICAL_SECTION g_bufLock;
static int              g_lockReady      = 0;
static char*            g_ringBuf        = NULL;
static int              g_ringLen        = 0;

static void Ring_Init(void) {
    if (!g_lockReady) {
        InitializeCriticalSection(&g_bufLock);
        g_lockReady = 1;
    }
    if (!g_ringBuf) {
        g_ringBuf = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, CON_RING_CAP);
        g_ringLen = 0;
    }
}

static void Ring_Append(const char* data, int len) {
    if (!data || len <= 0) return;
    if (!g_lockReady) Ring_Init();

    EnterCriticalSection(&g_bufLock);
    if (g_ringBuf) {
        if (len >= CON_RING_CAP - 1) {
            memcpy(g_ringBuf, data + (len - (CON_RING_CAP - 1)), CON_RING_CAP - 1);
            g_ringLen = CON_RING_CAP - 1;
            g_ringBuf[g_ringLen] = '\0';
        } else {
            if (g_ringLen + len >= CON_RING_CAP - 1) {
                int keep = CON_RING_CAP / 2;
                if (keep > g_ringLen) keep = g_ringLen;
                memmove(g_ringBuf, g_ringBuf + (g_ringLen - keep), (size_t)keep);
                g_ringLen = keep;
            }
            memcpy(g_ringBuf + g_ringLen, data, (size_t)len);
            g_ringLen += len;
            g_ringBuf[g_ringLen] = '\0';
        }
    }
    LeaveCriticalSection(&g_bufLock);
}

static int FormatSafeCData(int port, const char* tag, const char* payload, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 1) return 0;
    outBuf[0] = '\0';

    const char* safeTag = (tag && tag[0]) ? tag : "CDATA";
    int pos = snprintf(outBuf, (size_t)maxBytes, "<![CDATA[%d|%s|", port, safeTag);
    if (pos < 0 || pos >= maxBytes - 4) return 0;

    if (payload && payload[0]) {
        const char* p = payload;
        while (*p && pos < maxBytes - 4) {
            if (p[0] == ']' && p[1] == ']' && p[2] == '>') {
                const char* esc = "]]]]><![CDATA[>";
                int eLen = 15;
                if (pos + eLen >= maxBytes - 4) break;
                memcpy(outBuf + pos, esc, (size_t)eLen);
                pos += eLen;
                p += 3;
            } else {
                outBuf[pos++] = *p++;
            }
        }
    }

    if (pos + 3 < maxBytes) {
        memcpy(outBuf + pos, "]]>", 3);
        pos += 3;
    }
    outBuf[pos] = '\0';
    return pos;
}

static DWORD WINAPI CmdPipeReaderThread(LPVOID param) {
    (void)param;
    char buf[4096];
    DWORD bytesRead = 0;

    while (g_running && g_hChildStdOutRd) {
        DWORD avail = 0;
        if (!PeekNamedPipe(g_hChildStdOutRd, NULL, 0, NULL, &avail, NULL)) {
            break;
        }
        if (avail == 0) {
            Sleep(10);
            continue;
        }

        DWORD toRead = (avail < sizeof(buf) - 1) ? avail : (sizeof(buf) - 1);
        if (ReadFile(g_hChildStdOutRd, buf, toRead, &bytesRead, NULL) && bytesRead > 0) {
            buf[bytesRead] = '\0';
            Ring_Append(buf, (int)bytesRead);

            if (g_hwndAttached && IsWindow(g_hwndAttached)) {
                int allocCap = (int)bytesRead * 2 + 128;
                char* heapMsg = (char*)HeapAlloc(GetProcessHeap(), 0, (size_t)allocCap);
                if (heapMsg) {
                    int framedLen = FormatSafeCData(g_cdataPort, "STDOUT", buf, heapMsg, allocCap);
                    if (framedLen > 0) {
                        PostMessageA(g_hwndAttached, WM_AVIS_CONSOLE_CDATA, (WPARAM)framedLen, (LPARAM)heapMsg);
                    } else {
                        HeapFree(GetProcessHeap(), 0, heapMsg);
                    }
                }
            }
        }
    }
    return 0;
}

ACON_API int AvisCon_StartSession(const char* workDir) {
    Ring_Init();
    if (g_hCmdProcess && WaitForSingleObject(g_hCmdProcess, 0) == WAIT_TIMEOUT) {
        return 1;
    }

    char resolvedDir[MAX_PATH] = {0};
    if (workDir && workDir[0]) {
        strncpy_s(resolvedDir, sizeof(resolvedDir), workDir, _TRUNCATE);
    } else {
        GetCurrentDirectoryA(MAX_PATH, resolvedDir);
    }

    SECURITY_ATTRIBUTES sa = { sizeof(SECURITY_ATTRIBUTES), NULL, TRUE };
    HANDLE hChildStdInRd  = NULL;
    HANDLE hChildStdOutWr = NULL;

    if (!CreatePipe(&g_hChildStdOutRd, &hChildStdOutWr, &sa, 0)) return 0;
    SetHandleInformation(g_hChildStdOutRd, HANDLE_FLAG_INHERIT, 0);

    if (!CreatePipe(&hChildStdInRd, &g_hChildStdInWr, &sa, 0)) {
        CloseHandle(g_hChildStdOutRd);
        CloseHandle(hChildStdOutWr);
        g_hChildStdOutRd = NULL;
        return 0;
    }
    SetHandleInformation(g_hChildStdInWr, HANDLE_FLAG_INHERIT, 0);

    STARTUPINFOA si = {0};
    si.cb          = sizeof(STARTUPINFOA);
    si.dwFlags     = STARTF_USESTDHANDLES | STARTF_USESHOWWINDOW;
    si.wShowWindow = SW_HIDE;
    si.hStdInput   = hChildStdInRd;
    si.hStdOutput  = hChildStdOutWr;
    si.hStdError   = hChildStdOutWr;

    PROCESS_INFORMATION pi = {0};
    char cmdExe[] = "cmd.exe /Q";

    BOOL ok = CreateProcessA(
        NULL,
        cmdExe,
        NULL,
        NULL,
        TRUE,
        CREATE_NO_WINDOW,
        NULL,
        resolvedDir[0] ? resolvedDir : NULL,
        &si,
        &pi
    );

    CloseHandle(hChildStdInRd);
    CloseHandle(hChildStdOutWr);

    if (!ok) {
        CloseHandle(g_hChildStdInWr);
        CloseHandle(g_hChildStdOutRd);
        g_hChildStdInWr  = NULL;
        g_hChildStdOutRd = NULL;
        return 0;
    }

    g_hCmdProcess   = pi.hProcess;
    g_dwCmdPid      = pi.dwProcessId;
    CloseHandle(pi.hThread);

    g_running       = 1;
    g_hReaderThread = CreateThread(NULL, 0, CmdPipeReaderThread, NULL, 0, NULL);
    return 1;
}

ACON_API int AvisCon_AttachToWindow(HWND hwndPhpWindow, int cdataPort) {
    g_hwndAttached = hwndPhpWindow;
    g_cdataPort    = cdataPort;
    return IsWindow(hwndPhpWindow) ? 1 : 0;
}

ACON_API int AvisCon_IsRunning(void) {
    if (!g_hCmdProcess) return 0;
    return (WaitForSingleObject(g_hCmdProcess, 0) == WAIT_TIMEOUT) ? 1 : 0;
}

ACON_API uint32_t AvisCon_GetPid(void) {
    return (uint32_t)g_dwCmdPid;
}

ACON_API int AvisCon_WriteCmdA(const char* cmdLine) {
    if (!g_hChildStdInWr || !cmdLine) return 0;

    DWORD len = (DWORD)strlen(cmdLine);
    DWORD written = 0;
    if (!WriteFile(g_hChildStdInWr, cmdLine, len, &written, NULL)) return 0;

    if (len == 0 || cmdLine[len - 1] != '\n') {
        WriteFile(g_hChildStdInWr, "\r\n", 2, &written, NULL);
    }
    return 1;
}

ACON_API int AvisCon_WriteCDataA(const char* cdataBlock) {
    if (!g_hChildStdInWr || !cdataBlock) return 0;

    const char* start = cdataBlock;
    size_t len = strlen(cdataBlock);

    if (len >= 9 && strncmp(start, "<![CDATA[", 9) == 0) {
        start += 9;
        len -= 9;
        if (len >= 3 && strncmp(start + len - 3, "]]>", 3) == 0) {
            len -= 3;
        }
    }

    const char* p = start;
    const char* end = start + len;
    DWORD written = 0;

    while (p < end) {
        const char* nl = p;
        while (nl < end && *nl != '\r' && *nl != '\n') nl++;

        DWORD lineLen = (DWORD)(nl - p);
        if (lineLen > 0) {
            if (!WriteFile(g_hChildStdInWr, p, lineLen, &written, NULL)) return 0;
            if (!WriteFile(g_hChildStdInWr, "\r\n", 2, &written, NULL)) return 0;
        }

        if (nl < end && *nl == '\r') nl++;
        if (nl < end && *nl == '\n') nl++;
        p = nl;
    }
    return 1;
}

ACON_API int AvisCon_AvailableBytes(void) {
    if (!g_lockReady || !g_ringBuf) return 0;
    EnterCriticalSection(&g_bufLock);
    int n = g_ringLen;
    LeaveCriticalSection(&g_bufLock);
    return n;
}

ACON_API int AvisCon_ReadOutputA(char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 1) return 0;
    outBuf[0] = '\0';
    if (!g_lockReady || !g_ringBuf) return 0;

    EnterCriticalSection(&g_bufLock);
    int copyLen = (g_ringLen < maxBytes - 1) ? g_ringLen : (maxBytes - 1);
    if (copyLen > 0) {
        memcpy(outBuf, g_ringBuf, (size_t)copyLen);
        outBuf[copyLen] = '\0';
        int rem = g_ringLen - copyLen;
        if (rem > 0) {
            memmove(g_ringBuf, g_ringBuf + copyLen, (size_t)rem);
        }
        g_ringLen = rem;
        g_ringBuf[g_ringLen] = '\0';
    }
    LeaveCriticalSection(&g_bufLock);
    return copyLen;
}

ACON_API int AvisCon_ReadCDataA(const char* tag, char* outCDataBuf, int maxBytes) {
    if (!outCDataBuf || maxBytes <= 32) return 0;
    outCDataBuf[0] = '\0';

    int rawCap = (maxBytes / 2) - 32;
    if (rawCap <= 1) return 0;

    char* rawTmp = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)rawCap);
    if (!rawTmp) return 0;

    int rawRead = AvisCon_ReadOutputA(rawTmp, rawCap);
    int framedLen = 0;
    if (rawRead > 0) {
        framedLen = FormatSafeCData(g_cdataPort, tag ? tag : "OUTPUT", rawTmp, outCDataBuf, maxBytes);
    }
    HeapFree(GetProcessHeap(), 0, rawTmp);
    return framedLen;
}

ACON_API int AvisCon_PostCDataA(const char* tag, const char* payload) {
    if (!g_hwndAttached || !IsWindow(g_hwndAttached)) return 0;

    int payloadLen = payload ? (int)strlen(payload) : 0;
    int allocCap = payloadLen * 2 + 128;
    char* heapMsg = (char*)HeapAlloc(GetProcessHeap(), 0, (size_t)allocCap);
    if (!heapMsg) return 0;

    int n = FormatSafeCData(g_cdataPort, tag ? tag : "MSG", payload ? payload : "", heapMsg, allocCap);
    if (n <= 0) {
        HeapFree(GetProcessHeap(), 0, heapMsg);
        return 0;
    }

return PostMessageA(g_hwndAttached, WM_AVIS_CONSOLE_CDATA, (WPARAM)n, (LPARAM)heapMsg) != 0;
}
ACON_API void AvisCon_ClearBuffer(void) {
if (!g_lockReady || !g_ringBuf) return;
EnterCriticalSection(&g_bufLock);
g_ringLen = 0;
g_ringBuf[0] = '\0';
LeaveCriticalSection(&g_bufLock);
}
ACON_API void AvisCon_Shutdown(void) {
g_running = 0;
if (g_hChildStdInWr) {
DWORD w = 0;
WriteFile(g_hChildStdInWr, "exit\r\n", 6, &w, NULL);
CloseHandle(g_hChildStdInWr);
g_hChildStdInWr = NULL;
}
if (g_hReaderThread) {
WaitForSingleObject(g_hReaderThread, 500);
CloseHandle(g_hReaderThread);
g_hReaderThread = NULL;
}
if (g_hChildStdOutRd) {
CloseHandle(g_hChildStdOutRd);
g_hChildStdOutRd = NULL;
}
if (g_hCmdProcess) {
TerminateProcess(g_hCmdProcess, 0);
CloseHandle(g_hCmdProcess);
g_hCmdProcess = NULL;
}
g_dwCmdPid = 0;
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
(void)lpvReserved;
if (fdwReason == DLL_PROCESS_ATTACH) {
DisableThreadLibraryCalls(hinstDLL);
Ring_Init();
} else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
AvisCon_Shutdown();
if (g_lockReady) {
EnterCriticalSection(&g_bufLock);
if (g_ringBuf) {
HeapFree(GetProcessHeap(), 0, g_ringBuf);
g_ringBuf = NULL;
}
LeaveCriticalSection(&g_bufLock);
DeleteCriticalSection(&g_bufLock);
g_lockReady = 0;
}
}
return TRUE;
}