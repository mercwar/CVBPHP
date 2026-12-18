#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>

#define AVIS_FIO_API __declspec(dllexport)
#define AVIS_CALL __stdcall

wchar_t* Fio_ToWide(const char* utf8);
void     Fio_Free(void* p);
void     Fio_EnsureParentDirW(const wchar_t* wFilePath);

AVIS_FIO_API void AVIS_CALL AvisFio_FreeBuffer(void* ptr) {
    if (ptr) HeapFree(GetProcessHeap(), 0, ptr);
}

AVIS_FIO_API char* AVIS_CALL AvisFio_ReadAllUtf8W(const wchar_t* wPath, int* outLen) {
    if (outLen) *outLen = 0;
    if (!wPath || !wPath[0]) return NULL;

    HANDLE hFile = CreateFileW(wPath, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE, NULL, OPEN_EXISTING, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hFile == INVALID_HANDLE_VALUE) return NULL;

    LARGE_INTEGER li;
    if (!GetFileSizeEx(hFile, &li) || li.QuadPart > 0x3FFFFFFFLL) {
        CloseHandle(hFile);
        return NULL;
    }

    int size = (int)li.QuadPart;
    char* buf = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)size + 4);
    if (!buf) {
        CloseHandle(hFile);
        return NULL;
    }

    DWORD totalRead = 0;
    while (totalRead < (DWORD)size) {
        DWORD chunk = 0;
        if (!ReadFile(hFile, buf + totalRead, (DWORD)size - totalRead, &chunk, NULL) || chunk == 0) break;
        totalRead += chunk;
    }
    CloseHandle(hFile);

    if (totalRead >= 3 && (unsigned char)buf[0] == 0xEF && (unsigned char)buf[1] == 0xBB && (unsigned char)buf[2] == 0xBF) {
        int cleanLen = (int)totalRead - 3;
        MoveMemory(buf, buf + 3, (size_t)cleanLen);
        buf[cleanLen] = '\0';
        if (outLen) *outLen = cleanLen;
        return buf;
    }

    buf[totalRead] = '\0';
    if (outLen) *outLen = (int)totalRead;
    return buf;
}

AVIS_FIO_API char* AVIS_CALL AvisFio_ReadAllUtf8A(const char* utf8Path, int* outLen) {
    wchar_t* wPath = Fio_ToWide(utf8Path);
    if (!wPath) {
        if (outLen) *outLen = 0;
        return NULL;
    }
    char* res = AvisFio_ReadAllUtf8W(wPath, outLen);
    Fio_Free(wPath);
    return res;
}

AVIS_FIO_API int AVIS_CALL AvisFio_ReadAllWideW(const wchar_t* wPath, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return -1;
    outBuf[0] = L'\0';
    int utf8Len = 0;
    char* utf8 = AvisFio_ReadAllUtf8W(wPath, &utf8Len);
    if (!utf8) return -1;
    if (utf8Len == 0) {
        AvisFio_FreeBuffer(utf8);
        return 0;
    }
    int wChars = MultiByteToWideChar(CP_UTF8, 0, utf8, utf8Len, outBuf, maxChars - 1);
    AvisFio_FreeBuffer(utf8);
    if (wChars <= 0) return -1;
    outBuf[wChars] = L'\0';
    return wChars;
}

AVIS_FIO_API int AVIS_CALL AvisFio_WriteAllUtf8W(const wchar_t* wPath, const char* utf8Text, int byteLen) {
    if (!wPath || !wPath[0]) return 0;
    Fio_EnsureParentDirW(wPath);

    HANDLE hFile = CreateFileW(wPath, GENERIC_WRITE, FILE_SHARE_READ, NULL, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hFile == INVALID_HANDLE_VALUE) return 0;

    int toWrite = 0;
    if (utf8Text) {
        toWrite = (byteLen >= 0) ? byteLen : lstrlenA(utf8Text);
    }

    DWORD totalWritten = 0;
    while (totalWritten < (DWORD)toWrite) {
        DWORD chunk = 0;
        if (!WriteFile(hFile, utf8Text + totalWritten, (DWORD)toWrite - totalWritten, &chunk, NULL) || chunk == 0) {
            CloseHandle(hFile);
            return 0;
        }
        totalWritten += chunk;
    }

    CloseHandle(hFile);
    return 1;
}

AVIS_FIO_API int AVIS_CALL AvisFio_WriteAllUtf8A(const char* utf8Path, const char* utf8Text, int byteLen) {
    wchar_t* wPath = Fio_ToWide(utf8Path);
    if (!wPath) return 0;
    int ok = AvisFio_WriteAllUtf8W(wPath, utf8Text, byteLen);
    Fio_Free(wPath);
    return ok;
}

AVIS_FIO_API int AVIS_CALL AvisFio_WriteAllWideW(const wchar_t* wPath, const wchar_t* wText) {
    if (!wPath || !wPath[0]) return 0;
    const wchar_t* src = wText ? wText : L"";
    int utf8Len = WideCharToMultiByte(CP_UTF8, 0, src, -1, NULL, 0, NULL, NULL);
    if (utf8Len <= 0) return 0;

    char* utf8 = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)utf8Len);
    if (!utf8) return 0;
    WideCharToMultiByte(CP_UTF8, 0, src, -1, utf8, utf8Len, NULL, NULL);

    int ok = AvisFio_WriteAllUtf8W(wPath, utf8, utf8Len - 1);
    Fio_Free(utf8);
    return ok;
}
