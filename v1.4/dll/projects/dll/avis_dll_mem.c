#include "avis_dll_internal.h"

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Alloc(size_t bytes) {
    if (bytes == 0) bytes = 8;
    void* p = HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, bytes);
    return (uint64_t)(uintptr_t)p;
}

AVIS_DLL_API void AVIS_CALL AvisDll_ZeroMem(uint64_t ptr, size_t bytes) {
    if (ptr && bytes > 0) {
        SecureZeroMemory((void*)(uintptr_t)ptr, bytes);
    }
}

AVIS_DLL_API void AVIS_CALL AvisDll_FreeMem(uint64_t ptr) {
    if (ptr) {
        HeapFree(GetProcessHeap(), 0, (void*)(uintptr_t)ptr);
    }
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Utf8Alloc(const char* utf8Str) {
    if (!utf8Str) return 0;
    int len = lstrlenA(utf8Str);
    char* buf = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len + 1);
    if (!buf) return 0;
    CopyMemory(buf, utf8Str, (size_t)len);
    buf[len] = '\0';
    return (uint64_t)(uintptr_t)buf;
}

AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Utf8ToWideAlloc(const char* utf8Str) {
    if (!utf8Str) return 0;
    int needed = MultiByteToWideChar(CP_UTF8, 0, utf8Str, -1, NULL, 0);
    if (needed <= 0) return 0;
    wchar_t* wBuf = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)needed * sizeof(wchar_t));
    if (!wBuf) return 0;
    MultiByteToWideChar(CP_UTF8, 0, utf8Str, -1, wBuf, needed);
    return (uint64_t)(uintptr_t)wBuf;
}

AVIS_DLL_API int AVIS_CALL AvisDll_WideToUtf8(uint64_t wStrPtr, char* outUtf8, int maxBytes) {
    if (!wStrPtr || !outUtf8 || maxBytes <= 0) return 0;
    return WideCharToMultiByte(CP_UTF8, 0, (const wchar_t*)(uintptr_t)wStrPtr, -1, outUtf8, maxBytes, NULL, NULL);
}

AVIS_DLL_API int64_t AVIS_CALL AvisDll_ReadI64(uint64_t ptr, size_t byteOffset) {
    if (!ptr) return 0;
    return *(const int64_t*)((const uint8_t*)(uintptr_t)ptr + byteOffset);
}

AVIS_DLL_API void AVIS_CALL AvisDll_WriteI64(uint64_t ptr, size_t byteOffset, int64_t val) {
    if (!ptr) return;
    *(int64_t*)((uint8_t*)(uintptr_t)ptr + byteOffset) = val;
}

AVIS_DLL_API int32_t AVIS_CALL AvisDll_ReadI32(uint64_t ptr, size_t byteOffset) {
    if (!ptr) return 0;
    return *(const int32_t*)((const uint8_t*)(uintptr_t)ptr + byteOffset);
}

AVIS_DLL_API void AVIS_CALL AvisDll_WriteI32(uint64_t ptr, size_t byteOffset, int32_t val) {
    if (!ptr) return;
    *(int32_t*)((uint8_t*)(uintptr_t)ptr + byteOffset) = val;
}
