#ifndef AVIS_RICH_H
#define AVIS_RICH_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_RICH_EXPORTS)
  #define AVIS_RICH_API __declspec(dllexport)
#else
  #define AVIS_RICH_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Engine Bootstrap (Auto-loads Scintilla.dll + Lexilla.dll internally)
AVIS_RICH_API int   AVIS_CALL AvisRich_InitDirA(const char* utf8EngineDir);
AVIS_RICH_API int   AVIS_CALL AvisRich_InitDirW(const wchar_t* wEngineDir);
AVIS_RICH_API int   AVIS_CALL AvisRich_IsReady(void);
AVIS_RICH_API int   AVIS_CALL AvisRich_GetEngineInfoA(char* outJsonBuf, int maxBytes);

// Control Creation & Window Management
AVIS_RICH_API void* AVIS_CALL AvisRich_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height, const wchar_t* wLexerName);
AVIS_RICH_API void* AVIS_CALL AvisRich_CreateA(void* parentHwnd, int controlId, int x, int y, int width, int height, const char* utf8LexerName);
AVIS_RICH_API int   AVIS_CALL AvisRich_Destroy(void* hSci);
AVIS_RICH_API int   AVIS_CALL AvisRich_Resize(void* hSci, int x, int y, int width, int height);
AVIS_RICH_API int   AVIS_CALL AvisRich_SetReadOnly(void* hSci, int readOnly);
AVIS_RICH_API int   AVIS_CALL AvisRich_Clear(void* hSci);

// Lexer & Theme Configuration
AVIS_RICH_API int   AVIS_CALL AvisRich_SetLexerW(void* hSci, const wchar_t* wLexerName);
AVIS_RICH_API int   AVIS_CALL AvisRich_SetLexerA(void* hSci, const char* utf8LexerName);
AVIS_RICH_API int   AVIS_CALL AvisRich_ApplyDarkTheme(void* hSci, int fontSizePt, int showLineNumbers);

// Text Manipulation (Wide & UTF-8)
AVIS_RICH_API int   AVIS_CALL AvisRich_SetTextW(void* hSci, const wchar_t* wText);
AVIS_RICH_API int   AVIS_CALL AvisRich_SetTextA(void* hSci, const char* utf8Text);
AVIS_RICH_API int   AVIS_CALL AvisRich_AppendTextW(void* hSci, const wchar_t* wText);
AVIS_RICH_API int   AVIS_CALL AvisRich_AppendTextA(void* hSci, const char* utf8Text);
AVIS_RICH_API int   AVIS_CALL AvisRich_GetTextW(void* hSci, wchar_t* outBuf, int maxChars);
AVIS_RICH_API int   AVIS_CALL AvisRich_GetTextA(void* hSci, char* outUtf8Buf, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_RICH_H */
