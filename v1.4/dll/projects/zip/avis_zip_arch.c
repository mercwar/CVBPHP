#ifndef AVIS_ZIP_EXPORTS
#define AVIS_ZIP_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_zip.h"

wchar_t* Zip_ToWide(const char* utf8);
void     Zip_Free(void* p);
int      Zip_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);

static int FileExistsW(const wchar_t* path) {
    if (!path || !path[0]) return 0;
    DWORD attr = GetFileAttributesW(path);
    return (attr != INVALID_FILE_ATTRIBUTES && !(attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

static int DirExistsW(const wchar_t* path) {
    if (!path || !path[0]) return 0;
    DWORD attr = GetFileAttributesW(path);
    return (attr != INVALID_FILE_ATTRIBUTES && (attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

static void EnsureDirW(const wchar_t* wDirPath) {
    if (!wDirPath || !wDirPath[0] || DirExistsW(wDirPath)) return;
    int len = lstrlenW(wDirPath);
    wchar_t* buf = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(len + 2) * sizeof(wchar_t));
    if (!buf) return;
    lstrcpyW(buf, wDirPath);
    for (int i = 0; buf[i]; i++) if (buf[i] == L'/') buf[i] = L'\\';
    for (int i = 1; buf[i]; i++) {
        if (buf[i] == L'\\') {
            if (i == 2 && buf[1] == L':') continue;
            buf[i] = L'\0';
            CreateDirectoryW(buf, NULL);
            buf[i] = L'\\';
        }
    }
    CreateDirectoryW(buf, NULL);
    Zip_Free(buf);
}

static void EnsureParentDirW(const wchar_t* wFilePath) {
    if (!wFilePath || !wFilePath[0]) return;
    int lastSlash = -1;
    for (int i = 0; wFilePath[i]; i++) {
        if (wFilePath[i] == L'\\' || wFilePath[i] == L'/') lastSlash = i;
    }
    if (lastSlash <= 0) return;
    wchar_t* dir = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(lastSlash + 2) * sizeof(wchar_t));
    if (!dir) return;
    CopyMemory(dir, wFilePath, (size_t)lastSlash * sizeof(wchar_t));
    dir[lastSlash] = L'\0';
    EnsureDirW(dir);
    Zip_Free(dir);
}

static int ExecToolCaptureW(const wchar_t* wCmdLine, wchar_t* outLogBuf, int maxChars, int* outExitCode) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (outExitCode) *outExitCode = -1;
    if (!wCmdLine || !wCmdLine[0]) return 0;

    SECURITY_ATTRIBUTES sa;
    sa.nLength              = sizeof(sa);
    sa.lpSecurityDescriptor = NULL;
    sa.bInheritHandle       = TRUE;

    HANDLE hRead = NULL, hWrite = NULL;
    if (!CreatePipe(&hRead, &hWrite, &sa, 0)) return 0;
    SetHandleInformation(hRead, HANDLE_FLAG_INHERIT, 0);

    STARTUPINFOW si;
    ZeroMemory(&si, sizeof(si));
    si.cb          = sizeof(si);
    si.dwFlags     = STARTF_USESTDHANDLES | STARTF_USESHOWWINDOW;
    si.wShowWindow = SW_HIDE;
    si.hStdOutput  = hWrite;
    si.hStdError   = hWrite;
    si.hStdInput   = GetStdHandle(STD_INPUT_HANDLE);

    int cmdLen = lstrlenW(wCmdLine);
    wchar_t* mutCmd = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(cmdLen + 4) * sizeof(wchar_t));
    if (!mutCmd) {
        CloseHandle(hRead);
        CloseHandle(hWrite);
        return 0;
    }
    lstrcpyW(mutCmd, wCmdLine);

    PROCESS_INFORMATION pi;
    ZeroMemory(&pi, sizeof(pi));
    BOOL ok = CreateProcessW(NULL, mutCmd, NULL, NULL, TRUE, CREATE_NO_WINDOW, NULL, NULL, &si, &pi);
    Zip_Free(mutCmd);
    CloseHandle(hWrite);

    if (!ok) {
        CloseHandle(hRead);
        return 0;
    }

    DWORD cap = 65536;
    DWORD total = 0;
    char* raw = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, cap);
    if (raw) {
        for (;;) {
            if (total + 4096 >= cap) {
                DWORD nextCap = cap * 2;
                char* bigger = (char*)HeapReAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, raw, nextCap);
                if (!bigger) break;
                raw = bigger;
                cap = nextCap;
            }
            DWORD chunk = 0;
            if (!ReadFile(hRead, raw + total, 4096, &chunk, NULL) || chunk == 0) break;
            total += chunk;
        }
        raw[total] = '\0';
    }

    WaitForSingleObject(pi.hProcess, INFINITE);
    DWORD exitCode = 0;
    GetExitCodeProcess(pi.hProcess, &exitCode);

    CloseHandle(pi.hThread);
    CloseHandle(pi.hProcess);
    CloseHandle(hRead);

    if (outExitCode) *outExitCode = (int)exitCode;
    if (raw && total > 0 && outLogBuf && maxChars > 0) {
        MultiByteToWideChar(CP_UTF8, 0, raw, -1, outLogBuf, maxChars);
        outLogBuf[maxChars - 1] = L'\0';
    }
    Zip_Free(raw);
    return 1;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_PackW(const wchar_t* wSourcePathOrDir, const wchar_t* wOutZipPath, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wSourcePathOrDir || !wSourcePathOrDir[0] || !wOutZipPath || !wOutZipPath[0]) return 0;
    EnsureParentDirW(wOutZipPath);
    DeleteFileW(wOutZipPath);

    DWORD attr = GetFileAttributesW(wSourcePathOrDir);
    if (attr == INVALID_FILE_ATTRIBUTES) return 0;

    wchar_t cmd[2048] = {0};
    if (attr & FILE_ATTRIBUTE_DIRECTORY) {
        wsprintfW(cmd, L"tar.exe -a -c -f \"%s\" -C \"%s\" .", wOutZipPath, wSourcePathOrDir);
    } else {
        wchar_t parentDir[512] = {0};
        const wchar_t* fileName = wSourcePathOrDir;
        lstrcpynW(parentDir, wSourcePathOrDir, 512);
        int lastSlash = -1;
        for (int i = 0; parentDir[i]; i++) if (parentDir[i] == L'\\' || parentDir[i] == L'/') lastSlash = i;
        if (lastSlash >= 0) {
            parentDir[lastSlash] = L'\0';
            fileName = wSourcePathOrDir + lastSlash + 1;
            wsprintfW(cmd, L"tar.exe -a -c -f \"%s\" -C \"%s\" \"%s\"", wOutZipPath, parentDir, fileName);
        } else {
            wsprintfW(cmd, L"tar.exe -a -c -f \"%s\" \"%s\"", wOutZipPath, wSourcePathOrDir);
        }
    }

    int exitCode = -1;
    int launched = ExecToolCaptureW(cmd, outLogBuf, maxChars, &exitCode);
    if (launched && exitCode == 0 && FileExistsW(wOutZipPath)) return 1;

    wsprintfW(cmd,
        L"powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "
        L"\"Compress-Archive -Path '%s' -DestinationPath '%s' -Force\"",
        wSourcePathOrDir, wOutZipPath
    );
    launched = ExecToolCaptureW(cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0 && FileExistsW(wOutZipPath)) ? 1 : 0;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_PackA(const char* utf8SourcePathOrDir, const char* utf8OutZipPath, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wSrc = Zip_ToWide(utf8SourcePathOrDir);
    wchar_t* wZip = Zip_ToWide(utf8OutZipPath);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisZip_PackW(wSrc, wZip, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Zip_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Zip_Free(wLog);
    Zip_Free(wZip);
    Zip_Free(wSrc);
    return ok;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_ExtractW(const wchar_t* wZipPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wZipPath || !FileExistsW(wZipPath) || !wOutDir || !wOutDir[0]) return 0;
    EnsureDirW(wOutDir);

    wchar_t cmd[2048] = {0};
    wsprintfW(cmd, L"tar.exe -x -f \"%s\" -C \"%s\"", wZipPath, wOutDir);

    int exitCode = -1;
    int launched = ExecToolCaptureW(cmd, outLogBuf, maxChars, &exitCode);
    if (launched && exitCode == 0) return 1;

    wsprintfW(cmd,
        L"powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "
        L"\"Expand-Archive -Path '%s' -DestinationPath '%s' -Force\"",
        wZipPath, wOutDir
    );
    launched = ExecToolCaptureW(cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_ExtractA(const char* utf8ZipPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wZip = Zip_ToWide(utf8ZipPath);
    wchar_t* wOut = Zip_ToWide(utf8OutDir);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisZip_ExtractW(wZip, wOut, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Zip_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Zip_Free(wLog);
    Zip_Free(wOut);
    Zip_Free(wZip);
    return ok;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_ListW(const wchar_t* wZipPath, wchar_t* outListBuf, int maxChars) {
    if (outListBuf && maxChars > 0) outListBuf[0] = L'\0';
    if (!wZipPath || !FileExistsW(wZipPath)) return 0;

    wchar_t cmd[1200] = {0};
    wsprintfW(cmd, L"tar.exe -t -f \"%s\"", wZipPath);

    int exitCode = -1;
    int launched = ExecToolCaptureW(cmd, outListBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_ZIP_API int AVIS_CALL AvisZip_ListA(const char* utf8ZipPath, char* outUtf8ListBuf, int maxBytes) {
    wchar_t* wZip = Zip_ToWide(utf8ZipPath);
    wchar_t* wOut = (outUtf8ListBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisZip_ListW(wZip, wOut, maxBytes);
    if (wOut && outUtf8ListBuf && maxBytes > 0) Zip_ToUtf8(wOut, outUtf8ListBuf, maxBytes);

    Zip_Free(wOut);
    Zip_Free(wZip);
    return ok;
}
