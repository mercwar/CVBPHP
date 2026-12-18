#ifndef AVIS_DLL_H
#define AVIS_DLL_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_DLL_EXPORTS)
  #define AVIS_DLL_API __declspec(dllexport)
#else
  #define AVIS_DLL_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Module & Search Path Management (avis_dll_mod.c)
AVIS_DLL_API int      AVIS_CALL AvisDll_AddSearchDirW(const wchar_t* wDirPath);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_LoadW(const wchar_t* wDllNameOrPath);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_LoadA(const char* dllNameOrPath);
AVIS_DLL_API int      AVIS_CALL AvisDll_Free(uint64_t hModule);
AVIS_DLL_API void     AVIS_CALL AvisDll_FreeAll(void);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_GetProc(uint64_t hModule, const char* procName);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Resolve(const char* dllName, const char* procName);
AVIS_DLL_API uint32_t AVIS_CALL AvisDll_GetLastError(void);
AVIS_DLL_API int      AVIS_CALL AvisDll_GetLoadedCount(void);

// Native x64 Call Dispatcher (avis_dll_call.c)
AVIS_DLL_API int64_t  AVIS_CALL AvisDll_CallProc(uint64_t fnAddr, int argc, const int64_t* argv);
AVIS_DLL_API int64_t  AVIS_CALL AvisDll_Call(const char* dllName, const char* procName, int argc, const int64_t* argv);

// Heap, Struct & String Helpers (avis_dll_mem.c)
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Alloc(size_t bytes);
AVIS_DLL_API void     AVIS_CALL AvisDll_ZeroMem(uint64_t ptr, size_t bytes);
AVIS_DLL_API void     AVIS_CALL AvisDll_FreeMem(uint64_t ptr);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Utf8Alloc(const char* utf8Str);
AVIS_DLL_API uint64_t AVIS_CALL AvisDll_Utf8ToWideAlloc(const char* utf8Str);
AVIS_DLL_API int      AVIS_CALL AvisDll_WideToUtf8(uint64_t wStrPtr, char* outUtf8, int maxBytes);
AVIS_DLL_API int64_t  AVIS_CALL AvisDll_ReadI64(uint64_t ptr, size_t byteOffset);
AVIS_DLL_API void     AVIS_CALL AvisDll_WriteI64(uint64_t ptr, size_t byteOffset, int64_t val);
AVIS_DLL_API int32_t  AVIS_CALL AvisDll_ReadI32(uint64_t ptr, size_t byteOffset);
AVIS_DLL_API void     AVIS_CALL AvisDll_WriteI32(uint64_t ptr, size_t byteOffset, int32_t val);

#ifdef __cplusplus
}
#endif

#endif // AVIS_DLL_H
