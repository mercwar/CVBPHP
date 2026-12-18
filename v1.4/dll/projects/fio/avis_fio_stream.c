#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>

#define AVIS_FIO_API __declspec(dllexport)
#define AVIS_CALL __stdcall

wchar_t* Fio_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Fio_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

void Fio_EnsureParentDirW(const wchar_t* wFilePath);

AVIS_FIO_API uint64_t AVIS_CALL AvisFio_OpenReadW(const wchar_t* wPath) {
    if (!wPath || !wPath[0]) return 0;
    HANDLE h = CreateFileW(wPath, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE, NULL, OPEN_EXISTING, FILE_ATTRIBUTE_NORMAL, NULL);
    return (h == INVALID_HANDLE_VALUE) ? 0 : (uint64_t)(uintptr_t)h;
}

AVIS_FIO_API uint64_t AVIS_CALL AvisFio_OpenReadA(const char* utf8Path) {
    wchar_t* w = Fio_ToWide(utf8Path);
    uint64_t h = AvisFio_OpenReadW(w);
    Fio_Free(w);
    return h;
}

AVIS_FIO_API uint64_t AVIS_CALL AvisFio_OpenWriteW(const wchar_t* wPath, int appendMode) {
    if (!wPath || !wPath[0]) return 0;
    Fio_EnsureParentDirW(wPath);
    DWORD access = appendMode ? FILE_APPEND_DATA : GENERIC_WRITE;
    DWORD disp   = appendMode ? OPEN_ALWAYS : CREATE_ALWAYS;
    HANDLE h = CreateFileW(wPath, access, FILE_SHARE_READ, NULL, disp, FILE_ATTRIBUTE_NORMAL, NULL);
    return (h == INVALID_HANDLE_VALUE) ? 0 : (uint64_t)(uintptr_t)h;
}

AVIS_FIO_API uint64_t AVIS_CALL AvisFio_OpenWriteA(const char* utf8Path, int appendMode) {
    wchar_t* w = Fio_ToWide(utf8Path);
    uint64_t h = AvisFio_OpenWriteW(w, appendMode);
    Fio_Free(w);
    return h;
}

AVIS_FIO_API int64_t AVIS_CALL AvisFio_GetSize(uint64_t hFile) {
    if (!hFile) return -1;
    LARGE_INTEGER li;
    if (!GetFileSizeEx((HANDLE)(uintptr_t)hFile, &li)) return -1;
    return (int64_t)li.QuadPart;
}

AVIS_FIO_API int64_t AVIS_CALL AvisFio_Seek(uint64_t hFile, int64_t offset, int origin) {
    if (!hFile) return -1;
    DWORD method = FILE_BEGIN;
    if (origin == 1) method = FILE_CURRENT;
    else if (origin == 2) method = FILE_END;
    LARGE_INTEGER dist, newPos;
    dist.QuadPart = offset;
    if (!SetFilePointerEx((HANDLE)(uintptr_t)hFile, dist, &newPos, method)) return -1;
    return (int64_t)newPos.QuadPart;
}

AVIS_FIO_API int AVIS_CALL AvisFio_ReadBytes(uint64_t hFile, void* outBuf, int maxBytes) {
    if (!hFile || !outBuf || maxBytes <= 0) return -1;
    DWORD read = 0;
    if (!ReadFile((HANDLE)(uintptr_t)hFile, outBuf, (DWORD)maxBytes, &read, NULL)) return -1;
    return (int)read;
}

AVIS_FIO_API int AVIS_CALL AvisFio_WriteBytes(uint64_t hFile, const void* data, int byteCount) {
    if (!hFile || !data || byteCount < 0) return -1;
    if (byteCount == 0) return 0;
    DWORD written = 0;
    if (!WriteFile((HANDLE)(uintptr_t)hFile, data, (DWORD)byteCount, &written, NULL)) return -1;
    return (int)written;
}

AVIS_FIO_API int AVIS_CALL AvisFio_Flush(uint64_t hFile) {
    if (!hFile) return 0;
    return FlushFileBuffers((HANDLE)(uintptr_t)hFile) ? 1 : 0;
}

AVIS_FIO_API int AVIS_CALL AvisFio_Close(uint64_t hFile) {
    if (!hFile) return 0;
    return CloseHandle((HANDLE)(uintptr_t)hFile) ? 1 : 0;
}
