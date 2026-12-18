#ifndef AVIS_WV2_H
#define AVIS_WV2_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_WV2_EXPORTS)
  #define AVIS_WV2_API __declspec(dllexport)
#else
  #define AVIS_WV2_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Headless Engine Exports (Implemented in avis_wv2_headless.dll, ported by avis_wv2.dll)
AVIS_WV2_API int      AVIS_CALL AvisWv2_InitHeadlessW(const wchar_t* wUserDataDir, const wchar_t* wExtraArgs);
AVIS_WV2_API int      AVIS_CALL AvisWv2_InitHeadlessA(const char* utf8UserDataDir, const char* utf8ExtraArgs);
AVIS_WV2_API void     AVIS_CALL AvisWv2_Shutdown(void);
AVIS_WV2_API int      AVIS_CALL AvisWv2_IsReady(void);
AVIS_WV2_API void     AVIS_CALL AvisWv2_PumpEvents(int maxIterations);

AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_CreateHeadless(void);
AVIS_WV2_API int      AVIS_CALL AvisWv2_Close(uint64_t hView);

AVIS_WV2_API int      AVIS_CALL AvisWv2_NavigateW(uint64_t hView, const wchar_t* wUrl);
AVIS_WV2_API int      AVIS_CALL AvisWv2_NavigateA(uint64_t hView, const char* utf8Url);
AVIS_WV2_API int      AVIS_CALL AvisWv2_SetHtmlW(uint64_t hView, const wchar_t* wHtml);
AVIS_WV2_API int      AVIS_CALL AvisWv2_SetHtmlA(uint64_t hView, const char* utf8Html);
AVIS_WV2_API int      AVIS_CALL AvisWv2_Reload(uint64_t hView);
AVIS_WV2_API int      AVIS_CALL AvisWv2_Stop(uint64_t hView);

AVIS_WV2_API int      AVIS_CALL AvisWv2_GetUrlW(uint64_t hView, wchar_t* outBuf, int maxChars);
AVIS_WV2_API int      AVIS_CALL AvisWv2_GetUrlA(uint64_t hView, char* outUtf8Buf, int maxBytes);
AVIS_WV2_API int      AVIS_CALL AvisWv2_GetTitleW(uint64_t hView, wchar_t* outBuf, int maxChars);
AVIS_WV2_API int      AVIS_CALL AvisWv2_GetTitleA(uint64_t hView, char* outUtf8Buf, int maxBytes);

AVIS_WV2_API int      AVIS_CALL AvisWv2_ExecScriptW(uint64_t hView, const wchar_t* wJsCode, wchar_t* outResultBuf, int maxChars, int timeoutMs);
AVIS_WV2_API int      AVIS_CALL AvisWv2_ExecScriptA(uint64_t hView, const char* utf8JsCode, char* outUtf8ResultBuf, int maxBytes, int timeoutMs);
AVIS_WV2_API int      AVIS_CALL AvisWv2_PostMessageW(uint64_t hView, const wchar_t* wJsonOrText);
AVIS_WV2_API int      AVIS_CALL AvisWv2_PostMessageA(uint64_t hView, const char* utf8JsonOrText);
AVIS_WV2_API int      AVIS_CALL AvisWv2_PopMessageW(uint64_t hView, wchar_t* outBuf, int maxChars);
AVIS_WV2_API int      AVIS_CALL AvisWv2_PopMessageA(uint64_t hView, char* outUtf8Buf, int maxBytes);

// GUI Head Exports (Implemented in avis_wv2_head.dll using headless env, ported by avis_wv2.dll)
AVIS_WV2_API uint64_t AVIS_CALL AvisWv2_AttachHead(void* parentHwnd, int x, int y, int width, int height);
AVIS_WV2_API int      AVIS_CALL AvisWv2_ResizeHead(uint64_t hView, int x, int y, int width, int height);
AVIS_WV2_API int      AVIS_CALL AvisWv2_ShowHead(uint64_t hView, int visible);
AVIS_WV2_API int      AVIS_CALL AvisWv2_OpenDevTools(uint64_t hView);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_WV2_H */
