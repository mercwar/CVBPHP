#ifndef AVIS_PKG_EXPORTS
#define AVIS_PKG_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_pkg.h"

wchar_t* Pkg_ToWide(const char* utf8);
void     Pkg_Free(void* p);
int      Pkg_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);
int      Pkg_FileExistsW(const wchar_t* path);
void     Pkg_EnsureDirW(const wchar_t* wDirPath);
void     Pkg_EnsureParentDirW(const wchar_t* wFilePath);
int      Pkg_ExecProcessW(const wchar_t* wWorkDir, const wchar_t* wCmdLine, wchar_t* outLogBuf, int maxChars, int* outExitCode);

static int EndsWithIgnoreCaseW(const wchar_t* str, const wchar_t* suffix) {
    if (!str || !suffix) return 0;
    int sLen = lstrlenW(str);
    int xLen = lstrlenW(suffix);
    if (sLen < xLen) return 0;
    return (lstrcmpiW(str + (sLen - xLen), suffix) == 0) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipPackW(const wchar_t* wSourcePathOrDir, const wchar_t* wOutZipPath, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wSourcePathOrDir || !wSourcePathOrDir[0] || !wOutZipPath || !wOutZipPath[0]) return 0;
    Pkg_EnsureParentDirW(wOutZipPath);
    DeleteFileW(wOutZipPath);

    DWORD attr = GetFileAttributesW(wSourcePathOrDir);
    if (attr == INVALID_FILE_ATTRIBUTES) return 0;

    wchar_t cmd[1600] = {0};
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
    int launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    if (launched && exitCode == 0 && Pkg_FileExistsW(wOutZipPath)) return 1;

    // PowerShell Compress-Archive fallback
    wsprintfW(cmd,
        L"powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "
        L"\"Compress-Archive -Path '%s' -DestinationPath '%s' -Force\"",
        wSourcePathOrDir, wOutZipPath
    );
    launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0 && Pkg_FileExistsW(wOutZipPath)) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipPackA(const char* utf8SourcePathOrDir, const char* utf8OutZipPath, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wSrc = Pkg_ToWide(utf8SourcePathOrDir);
    wchar_t* wZip = Pkg_ToWide(utf8OutZipPath);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_ZipPackW(wSrc, wZip, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Pkg_Free(wLog);
    Pkg_Free(wZip);
    Pkg_Free(wSrc);
    return ok;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipExtractW(const wchar_t* wZipPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars) {
    if (outLogBuf && maxChars > 0) outLogBuf[0] = L'\0';
    if (!wZipPath || !Pkg_FileExistsW(wZipPath) || !wOutDir || !wOutDir[0]) return 0;
    Pkg_EnsureDirW(wOutDir);

    wchar_t cmd[1600] = {0};
    wsprintfW(cmd, L"tar.exe -x -f \"%s\" -C \"%s\"", wZipPath, wOutDir);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    if (launched && exitCode == 0) return 1;

    // PowerShell Expand-Archive fallback
    wsprintfW(cmd,
        L"powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "
        L"\"Expand-Archive -Path '%s' -DestinationPath '%s' -Force\"",
        wZipPath, wOutDir
    );
    launched = Pkg_ExecProcessW(NULL, cmd, outLogBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipExtractA(const char* utf8ZipPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wZip = Pkg_ToWide(utf8ZipPath);
    wchar_t* wOut = Pkg_ToWide(utf8OutDir);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_ZipExtractW(wZip, wOut, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Pkg_Free(wLog);
    Pkg_Free(wOut);
    Pkg_Free(wZip);
    return ok;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipListW(const wchar_t* wZipPath, wchar_t* outListBuf, int maxChars) {
    if (outListBuf && maxChars > 0) outListBuf[0] = L'\0';
    if (!wZipPath || !Pkg_FileExistsW(wZipPath)) return 0;

    wchar_t cmd[700] = {0};
    wsprintfW(cmd, L"tar.exe -t -f \"%s\"", wZipPath);

    int exitCode = -1;
    int launched = Pkg_ExecProcessW(NULL, cmd, outListBuf, maxChars, &exitCode);
    return (launched && exitCode == 0) ? 1 : 0;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipListA(const char* utf8ZipPath, char* outUtf8ListBuf, int maxBytes) {
    wchar_t* wZip = Pkg_ToWide(utf8ZipPath);
    wchar_t* wOut = (outUtf8ListBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_ZipListW(wZip, wOut, maxBytes);
    if (wOut && outUtf8ListBuf && maxBytes > 0) Pkg_ToUtf8(wOut, outUtf8ListBuf, maxBytes);

    Pkg_Free(wOut);
    Pkg_Free(wZip);
    return ok;
}

AVIS_PKG_API int AVIS_CALL AvisPkg_AutoExtractW(const wchar_t* wArchivePath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars) {
    if (!wArchivePath || !Pkg_FileExistsW(wArchivePath)) return 0;
    if (EndsWithIgnoreCaseW(wArchivePath, L".cab")) {
        return AvisPkg_CabExtractW(wArchivePath, wOutDir, outLogBuf, maxChars);
    }
    return AvisPkg_ZipExtractW(wArchivePath, wOutDir, outLogBuf, maxChars);
}

AVIS_PKG_API int AVIS_CALL AvisPkg_AutoExtractA(const char* utf8ArchivePath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes) {
    wchar_t* wArc = Pkg_ToWide(utf8ArchivePath);
    wchar_t* wOut = Pkg_ToWide(utf8OutDir);
    wchar_t* wLog = (outUtf8LogBuf && maxBytes > 0) ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t)) : NULL;

    int ok = AvisPkg_AutoExtractW(wArc, wOut, wLog, maxBytes);
    if (wLog && outUtf8LogBuf && maxBytes > 0) Pkg_ToUtf8(wLog, outUtf8LogBuf, maxBytes);

    Pkg_Free(wLog);
    Pkg_Free(wOut);
    Pkg_Free(wArc);
    return ok;
}