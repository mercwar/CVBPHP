#define WIN32_LEAN_AND_MEAN
#include <windows.h>

#define AVIS_FIO_API __declspec(dllexport)
#define AVIS_CALL __stdcall

wchar_t* Fio_ToWide(const char* utf8);
void     Fio_Free(void* p);

AVIS_FIO_API int AVIS_CALL AvisFio_FileExistsW(const wchar_t* wPath) {
    if (!wPath || !wPath[0]) return 0;
    DWORD attr = GetFileAttributesW(wPath);
    return (attr != INVALID_FILE_ATTRIBUTES && !(attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_FileExistsA(const char* utf8Path) {
    wchar_t* w = Fio_ToWide(utf8Path);
    int res = AvisFio_FileExistsW(w);
    Fio_Free(w);
    return res;
}

AVIS_FIO_API int AVIS_CALL AvisFio_DirExistsW(const wchar_t* wPath) {
    if (!wPath || !wPath[0]) return 0;
    DWORD attr = GetFileAttributesW(wPath);
    return (attr != INVALID_FILE_ATTRIBUTES && (attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_DirExistsA(const char* utf8Path) {
    wchar_t* w = Fio_ToWide(utf8Path);
    int res = AvisFio_DirExistsW(w);
    Fio_Free(w);
    return res;
}

AVIS_FIO_API int AVIS_CALL AvisFio_MakeDirW(const wchar_t* wDirPath) {
    if (!wDirPath || !wDirPath[0]) return 0;
    if (AvisFio_DirExistsW(wDirPath)) return 1;

    int len = lstrlenW(wDirPath);
    wchar_t* buf = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(len + 2) * sizeof(wchar_t));
    if (!buf) return 0;
    lstrcpyW(buf, wDirPath);

    for (int i = 0; buf[i]; i++) {
        if (buf[i] == L'/') buf[i] = L'\\';
    }

    for (int i = 1; buf[i]; i++) {
        if (buf[i] == L'\\') {
            if (i == 2 && buf[1] == L':') continue;
            buf[i] = L'\0';
            if (!AvisFio_DirExistsW(buf)) CreateDirectoryW(buf, NULL);
            buf[i] = L'\\';
        }
    }

    int ok = AvisFio_DirExistsW(buf) ? 1 : (CreateDirectoryW(buf, NULL) ? 1 : 0);
    Fio_Free(buf);
    return ok;
}

AVIS_FIO_API int AVIS_CALL AvisFio_MakeDirA(const char* utf8DirPath) {
    wchar_t* w = Fio_ToWide(utf8DirPath);
    int res = AvisFio_MakeDirW(w);
    Fio_Free(w);
    return res;
}

void Fio_EnsureParentDirW(const wchar_t* wFilePath) {
    if (!wFilePath || !wFilePath[0]) return;
    int len = lstrlenW(wFilePath);
    int lastSlash = -1;
    for (int i = 0; i < len; i++) {
        if (wFilePath[i] == L'\\' || wFilePath[i] == L'/') lastSlash = i;
    }
    if (lastSlash <= 0) return;

    wchar_t* dir = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(lastSlash + 2) * sizeof(wchar_t));
    if (!dir) return;
    CopyMemory(dir, wFilePath, (size_t)lastSlash * sizeof(wchar_t));
    dir[lastSlash] = L'\0';
    AvisFio_MakeDirW(dir);
    Fio_Free(dir);
}

AVIS_FIO_API int AVIS_CALL AvisFio_DeleteFileW(const wchar_t* wPath) {
    if (!wPath || !wPath[0]) return 0;
    SetFileAttributesW(wPath, FILE_ATTRIBUTE_NORMAL);
    return DeleteFileW(wPath) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_DeleteFileA(const char* utf8Path) {
    wchar_t* w = Fio_ToWide(utf8Path);
    int res = AvisFio_DeleteFileW(w);
    Fio_Free(w);
    return res;
}

AVIS_FIO_API int AVIS_CALL AvisFio_CopyFileW(const wchar_t* wSrc, const wchar_t* wDst, int overwrite) {
    if (!wSrc || !wDst || !wSrc[0] || !wDst[0]) return 0;
    Fio_EnsureParentDirW(wDst);
    return CopyFileW(wSrc, wDst, overwrite ? FALSE : TRUE) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_CopyFileA(const char* utf8Src, const char* utf8Dst, int overwrite) {
    wchar_t* ws = Fio_ToWide(utf8Src);
    wchar_t* wd = Fio_ToWide(utf8Dst);
    int res = AvisFio_CopyFileW(ws, wd, overwrite);
    Fio_Free(wd);
    Fio_Free(ws);
    return res;
}

AVIS_FIO_API int AVIS_CALL AvisFio_MoveFileW(const wchar_t* wSrc, const wchar_t* wDst, int overwrite) {
    if (!wSrc || !wDst || !wSrc[0] || !wDst[0]) return 0;
    Fio_EnsureParentDirW(wDst);
    DWORD flags = MOVEFILE_COPY_ALLOWED | (overwrite ? MOVEFILE_REPLACE_EXISTING : 0);
    return MoveFileExW(wSrc, wDst, flags) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_MoveFileA(const char* utf8Src, const char* utf8Dst, int overwrite) {
    wchar_t* ws = Fio_ToWide(utf8Src);
    wchar_t* wd = Fio_ToWide(utf8Dst);
    int res = AvisFio_MoveFileW(ws, wd, overwrite);
    Fio_Free(wd);
    Fio_Free(ws);
    return res;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}
