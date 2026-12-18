#ifndef AVIS_PHP_H
#define AVIS_PHP_H

#ifndef WIN32_LEAN_AND_MEAN
#define WIN32_LEAN_AND_MEAN
#endif
#include <windows.h>
#include <stdint.h>

#ifdef AVIS_PHP_EXPORTS
#define AVIS_PHP_API __declspec(dllexport)
#else
#define AVIS_PHP_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

/* Entry point invoked by avis.dll after avis_dll loader is initialized */
AVIS_PHP_API int CALLBACK AvisPhp_DispatchW(
    HWND hwnd,
    HINSTANCE hinst,
    const wchar_t* extDir,
    const wchar_t* redistDir,
    LPWSTR cmdLine,
    int nCmdShow
);

/* Direct execution entry points */
AVIS_PHP_API int         AvisPhp_RunEngine(int mode, const wchar_t* inFileW, const wchar_t* outFileW);
AVIS_PHP_API void        AvisPhp_StreamClear(void);
AVIS_PHP_API void        AvisPhp_StreamAppendUtf8(const char* str, size_t len);
AVIS_PHP_API size_t      AvisPhp_StreamGetLength(void);
AVIS_PHP_API const char* AvisPhp_StreamGetBuffer(void);
AVIS_PHP_API int         AvisPhp_SetCData(const void* pData, uint32_t byteSize);
AVIS_PHP_API uint32_t    AvisPhp_GetCData(void* outBuf, uint32_t maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_PHP_H */
