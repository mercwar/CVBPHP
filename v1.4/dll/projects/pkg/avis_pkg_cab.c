#ifndef AVIS_PKG_EXPORTS
#define AVIS_PKG_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_pkg.h"

wchar_t* Pkg_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Pkg_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

int Pkg_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

int Pkg_FileExistsW(const wchar_t* path) {
    if (!path || !path[0]) return 0;
    DWORD attr = GetFileAttributesW(path);
    return (attr != INVALID_FILE_ATTRIBUTES && !(attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

int Pkg_DirExistsW(const wchar_t* path) {
    if (!path || !path[0]) return 0;
    DWORD attr = GetFileAttributesW(path);
    return (attr != INVALID_FILE_ATTRIBUTES && (attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

void Pkg_EnsureDirW(const wchar_t* wDirPath) {
    if (!wDirPath || !wDirPath[0] || Pkg_DirExistsW(wDirPath)) return;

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
    Pkg_Free(buf);
}

void Pkg_EnsureParentDirW(const wchar_t* wFilePath) {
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
    Pkg_EnsureDirW(dir);
    Pkg_Free(dir);
}

int Pkg_ExecProcessW(const wchar_t* wWorkDir, const wchar_t* wCmdLine, wchar_t* outLogBuf, int maxChars, int* outExitCode) {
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
    BOOL ok = CreateProcessW(
        NULL, mutCmd, NULL, NULL, TRUE,
        CREATE_NO_WINDOW, NULL,
        (wWorkDir && wWorkDir[0]) ? wWorkDir : NULL,
        &si, &pi
    );
    Pkg_Free(mutCmd);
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
    Pkg_Free(raw);
    return 1;
}

static void WriteDdfTreeRecursive(HANDLE hFile, const wchar_t* baseDir, const wchar_t* relSubDir) {
    wchar_t searchPat[600] = {0};
    if (relSubDir && relSubDir[0]) {
        wsprintfW(searchPat, L"%s\\%s\\*", baseDir, relSubDir);
        char destLine[600] = {0};
        char uRel[512] = {0};
        WideCharToMultiByte(CP_UTF8, 0, relSubDir, -1, uRel, sizeof(uRel), NULL, NULL);
        wsprintfA(destLine, ".Set DestinationDir=\"%s\"\r\n", uRel);
        DWORD w = 0;
        WriteFile(hFile, destLine, (DWORD)lstrlenA(destLine), &w, NULL);
    } else {
        wsprintfW(searchPat, L"%s\\*", baseDir);
        const char* rootDest = ".Set DestinationDir=\"\"\r\n";
        DWORD w = 0;
        WriteFile(hFile, rootDest, (DWORD)lstrlenA(rootDest), &w, NULL);
    }

    WIN32_FIND_DATAW fd;
    HANDLE hFind = FindFirstFileW(searchPat, &fd);
    if (hFind == INVALID_HANDLE_VALUE) return;

    do {
        if (fd.cFileName[0] == L'.' && (fd.cFileName[1] == L'\0' || (fd.cFileName[1] == L'.' && fd.cFileName[2] == L'\0'))) {
            continue;
        }
        if (!(fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY)) {
            wchar_t fullFile[600] = {0};
            if (relSubDir && relSubDir[0]) wsprintfW(fullFile, L"%s\\%s\\%s", baseDir, relSubDir, fd.cFileName);
            else wsprintfW(fullFile, L"%s\\%s", baseDir, fd.cFileName);

            char uFull[600] = {0};
            char line[620]  = {0};
            WideCharToMultiByte(CP_UTF8, 0, fullFile, -1, uFull, sizeof(uFull), NULL, NULL);
            wsprintfA(line, "\"%s\"\r\n", uFull);
            DWORD w = 0;
            WriteFile(hFile, line, (DWORD)lstrlenA(line), &w, NULL);
        }
    } while (FindNextFileW(hFind, &fd));
    FindClose(hFind);

    hFind = FindFirstFileW(searchPat, &fd);
    if (hFind == INVALID_HANDLE_VALUE) return;
    do {
        if (fd.cFileName[0] == L'.' && (fd.cFileName[1] == L'\0' || (fd.cFileName[1] == L'.' && fd.cFileName[2] == L'\0'))) {
            continue;
        }
        if (fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) {
            wchar_t nextRel[512] = {0};
            if (relSubDir && relSubDir[0]) wsprintfW(nextRel, L"%s\\%s", relSubDir, fd.cFileName);
            else lstrcpynW(nextRel, fd.cFileName, 512);
            WriteDdfTreeRecursive(hFile, baseDir, nextRel);
        }
    } while (FindNextFileW(hFind, &fd));
    FindClose(hFind);
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackDirW(const wchar_t* wSourceDir, const wchar_t* wOutCabPath, int compType, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wSourceDir || !Pkg_DirExistsW(wSourceDir) || !wOutCabPath || !wOutCabPath[0]) return 0;
    Pkg_EnsureParentDirW(wOutCabPath);
    DeleteFileW(wOutCabPath);

    wchar_t outDir[512] = {0};
    wchar_t cabName[260] = {0};
    lstrcpynW(outDir, wOutCabPath, 512);
    int lastSlash = -1;
    for (int i = 0; outDir[i]; i++) if (outDir[i] == L'\\' || outDir[i] == L'/') lastSlash = i;
    if (lastSlash >= 0) {
        lstrcpynW(cabName, outDir + lastSlash + 1, 260);
        outDir[lastSlash] = L'\0';
    } else {
        GetCurrentDirectoryW(512, outDir);
        lstrcpynW(cabName, wOutCabPath, 260);
    }

    wchar_t tempDir[512] = {0};
    wchar_t ddfPath[560] = {0};
    GetTempPathW(512, tempDir);
    wsprintfW(ddfPath, L"%savis_cab_%u.ddf", tempDir, GetCurrentProcessId());

    HANDLE hDdf = CreateFileW(ddfPath, GENERIC_WRITE, 0, NULL, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hDdf == INVALID_HANDLE_VALUE) return 0;

    const char* compStr = "MSZIP";
    const char* compFlag = "ON";
    if (compType == AVIS_CAB_LZX) {
        compStr = "LZX";
    } else if (compType == AVIS_CAB_NONE) {
        compFlag = "OFF";
    }

    char uOutDir[512] = {0}, uCabName[260] = {0}, hdr[1200] = {0};
    WideCharToMultiByte(CP_UTF8, 0, outDir, -1, uOutDir, sizeof(uOutDir), NULL, NULL);
    WideCharToMultiByte(CP_UTF8, 0, cabName, -1, uCabName, sizeof(uCabName), NULL, NULL);

    wsprintfA(hdr,
        ".OPTION EXPLICIT\r\n"
        ".Set CabinetNameTemplate=\"%s\"\r\n"
        ".Set DiskDirectory1=\"%s\"\r\n"
        ".Set CompressionType=%s\r\n"
        ".Set Cabinet=ON\r\n"
        ".Set Compress=%s\r\n"
        ".Set MaxDiskSize=0\r\n",
        uCabName, uOutDir, compStr, compFlag
    );
    DWORD w = 0;
    WriteFile(hDdf, hdr, (DWORD)lstrlenA(hdr), &w, NULL);
    WriteDdfTreeRecursive(hDdf, wSourceDir, L"");
    CloseHandle(hDdf);

    wchar_t cmd[700] = {0};
    wsprintfW(cmd, L"makecab.exe /F \"%s\"", ddfPath);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(tempDir, cmd, outLogBuf, maxChars, &exitCode);
    DeleteFileW(ddfPath);

    wchar_t setupInf[560] = {0}, setupRpt[560] = {0};
    wsprintfW(setupInf, L"%ssetup.inf", tempDir);
wsprintfW(setupRpt, L"%ssetup.rpt", tempDir);
DeleteFileW(setupInf);
DeleteFileW(setupRpt);
return (launched && exitCode == 0 && Pkg_FileExistsW(wOutCabPath)) ? 1 : 0;
}
AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackDirA(const char* utf8SourceDir, const char* utf8OutCabPath, int compType, char* outUtf8LogBuf, int maxBytes) {
wchar_t* wSrc = Pkg_ToWide(utf8SourceDir);
wchar_t* wCab = Pkg_ToWide(utf8OutCabPath);
wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;
int ok = AvisPkg_CabPackDirW(wSrc, wCab, compType, wLog, maxBytes);
if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);
Pkg_Free(wLog);
Pkg_Free(wCab);
Pkg_Free(wSrc);
return ok;
}
AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackFileW(const wchar_t* wSourceFile, const wchar_t* wOutCabPath, int compType, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wSourceFile || !Pkg_FileExistsW(wSourceFile) || !wOutCabPath || !wOutCabPath[0]) return 0;
    Pkg_EnsureParentDirW(wOutCabPath);
    DeleteFileW(wOutCabPath);

    const wchar_t* compArg = L"MSZIP";
    if (compType == AVIS_CAB_LZX) compArg = L"LZX";
    else if (compType == AVIS_CAB_NONE) compArg = L"NONE";

    wchar_t cmd[1200] = {0};
    wsprintfW(cmd, L"makecab.exe /D CompressionType=%s \"%s\" \"%s\"", compArg, wSourceFile, wOutCabPath);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0 && Pkg_FileExistsW(wOutCabPath)) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackFileA(const char* utf8SourceFile, const char* utf8OutCabPath, int compType, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wSrc = Pkg_ToWide(utf8SourceFile);
    wchar_t* wCab = Pkg_ToWide(utf8OutCabPath);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_CabPackFileW(wSrc, wCab, compType, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Pkg_Free(wLog);
    Pkg_Free(wCab);
    Pkg_Free(wSrc);
    return ok;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabExtractW(const wchar_t* wCabPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wCabPath || !Pkg_FileExistsW(wCabPath) || !wOutDir || !wOutDir[0]) return 0;
    Pkg_EnsureDirW(wOutDir);

    wchar_t cmd[1200] = {0};
    wsprintfW(cmd, L"expand.exe -F:* \"%s\" \"%s\"", wCabPath, wOutDir);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabExtractA(const char* utf8CabPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wCab = Pkg_ToWide(utf8CabPath);
    wchar_t* wOut = Pkg_ToWide(utf8OutDir);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_CabExtractW(wCab, wOut, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Pkg_Free(wLog);
    Pkg_Free(wOut);
    Pkg_Free(wCab);
    return ok;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabListW(const wchar_t* wCabPath, wchar_t* outListBuf, int maxChars) {
    if (outListBuf && maxChars > 0) outListBuf[0] = L'\0';
    if (!wCabPath || !Pkg_FileExistsW(wCabPath)) return 0;

    wchar_t cmd[700] = {0};
    wsprintfW(cmd, L"expand.exe -D \"%s\"", wCabPath);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(NULL, cmd, outListBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_CabListA(const char* utf8CabPath, char* outUtf8ListBuf, int maxBytes) {
    wchar_t* wCab = Pkg_ToWide(utf8CabPath);
    wchar_t* wOut = (outUtf8ListBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_CabListW(wCab, wOut, maxBytes);
    if (wOut && outUtf8ListBuf && maxBytes > 0) Pkg_ToUtf8(wOut, outUtf8ListBuf, maxBytes);

    Pkg_Free(wOut);
    Pkg_Free(wCab);
    return ok;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    }
    return TRUE;
}
