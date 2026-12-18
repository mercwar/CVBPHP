#ifndef AVIS_RICH_EXPORTS
#define AVIS_RICH_EXPORTS
#endif
#include "avis_rich.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

#define SCI_CLEARALL      2004
#define SCI_GOTOPOS       2025
#define SCI_SCROLLCARET   2169
#define SCI_SETREADONLY   2171
#define SCI_SETTEXT       2181
#define SCI_GETTEXT       2182
#define SCI_GETTEXTLENGTH 2183
#define SCI_APPENDTEXT    2282

int     RichEngine_EnsureLoaded(void);
HMODULE RichEngine_GetScintillaInstance(void);

AVIS_RICH_API void* AVIS_CALL AvisRich_CreateA(void* parentHwnd, int controlId, int x, int y, int width, int height, const char* utf8LexerName) {
    if (!RichEngine_EnsureLoaded()) return NULL;

    HWND hSci = CreateWindowExW(
        0,
        L"Scintilla",
        L"",
        WS_CHILD | WS_VISIBLE | WS_CLIPCHILDREN | WS_TABSTOP,
        x, y,
        (width > 0) ? width : 800,
        (height > 0) ? height : 500,
        (HWND)parentHwnd,
        (HMENU)(INT_PTR)controlId,
        RichEngine_GetScintillaInstance(),
        NULL
    );

    if (!hSci) return NULL;

    AvisRich_SetLexerA((void*)hSci, (utf8LexerName && utf8LexerName[0]) ? utf8LexerName : "avis");
    AvisRich_ApplyDarkTheme((void*)hSci, 11, 1);
    return (void*)hSci;
}

AVIS_RICH_API void* AVIS_CALL AvisRich_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height, const wchar_t* wLexerName) {
    char lexerName[128] = "avis";
    if (wLexerName && wLexerName[0]) {
        WideCharToMultiByte(CP_UTF8, 0, wLexerName, -1, lexerName, sizeof(lexerName), NULL, NULL);
    }
    return AvisRich_CreateA(parentHwnd, controlId, x, y, width, height, lexerName);
}

AVIS_RICH_API int AVIS_CALL AvisRich_Destroy(void* hSci) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    return DestroyWindow((HWND)hSci) ? 1 : 0;
}

AVIS_RICH_API int AVIS_CALL AvisRich_SetTextA(void* hSci, const char* utf8Text) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    SendMessageA((HWND)hSci, SCI_SETTEXT, 0, (LPARAM)(utf8Text ? utf8Text : ""));
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_SetTextW(void* hSci, const wchar_t* wText) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    const wchar_t* src = wText ? wText : L"";
    int utf8Len = WideCharToMultiByte(CP_UTF8, 0, src, -1, NULL, 0, NULL, NULL);
    if (utf8Len <= 0) return 0;

    char* utf8 = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)utf8Len);
    if (!utf8) return 0;
    WideCharToMultiByte(CP_UTF8, 0, src, -1, utf8, utf8Len, NULL, NULL);

    SendMessageA((HWND)hSci, SCI_SETTEXT, 0, (LPARAM)utf8);
    HeapFree(GetProcessHeap(), 0, utf8);
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_AppendTextA(void* hSci, const char* utf8Text) {
    if (!hSci || !IsWindow((HWND)hSci) || !utf8Text || !utf8Text[0]) return 0;
    HWND hwnd = (HWND)hSci;
    int len = lstrlenA(utf8Text);
    SendMessageA(hwnd, SCI_APPENDTEXT, (WPARAM)len, (LPARAM)utf8Text);
    int endPos = (int)SendMessageA(hwnd, SCI_GETTEXTLENGTH, 0, 0);
    SendMessageA(hwnd, SCI_GOTOPOS, (WPARAM)endPos, 0);
    SendMessageA(hwnd, SCI_SCROLLCARET, 0, 0);
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_AppendTextW(void* hSci, const wchar_t* wText) {
    if (!hSci || !IsWindow((HWND)hSci) || !wText || !wText[0]) return 0;
    int utf8Len = WideCharToMultiByte(CP_UTF8, 0, wText, -1, NULL, 0, NULL, NULL);
    if (utf8Len <= 1) return 0;

    char* utf8 = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)utf8Len);
    if (!utf8) return 0;
    WideCharToMultiByte(CP_UTF8, 0, wText, -1, utf8, utf8Len, NULL, NULL);

    int ok = AvisRich_AppendTextA(hSci, utf8);
    HeapFree(GetProcessHeap(), 0, utf8);
    return ok;
}

AVIS_RICH_API int AVIS_CALL AvisRich_GetTextA(void* hSci, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    if (!hSci || !IsWindow((HWND)hSci)) return 0;

    HWND hwnd = (HWND)hSci;
    int totalBytes = (int)SendMessageA(hwnd, SCI_GETTEXTLENGTH, 0, 0);
    if (totalBytes <= 0) return 0;

    int copyLen = (totalBytes < maxBytes - 1) ? totalBytes : (maxBytes - 1);
    SendMessageA(hwnd, SCI_GETTEXT, (WPARAM)(copyLen + 1), (LPARAM)outUtf8Buf);
    outUtf8Buf[copyLen] = '\0';
    return copyLen;
}

AVIS_RICH_API int AVIS_CALL AvisRich_GetTextW(void* hSci, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!hSci || !IsWindow((HWND)hSci)) return 0;

    HWND hwnd = (HWND)hSci;
    int totalBytes = (int)SendMessageA(hwnd, SCI_GETTEXTLENGTH, 0, 0);
    if (totalBytes <= 0) return 0;

    char* utf8 = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)totalBytes + 2);
    if (!utf8) return 0;
    SendMessageA(hwnd, SCI_GETTEXT, (WPARAM)(totalBytes + 1), (LPARAM)utf8);

    int wChars = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, outBuf, maxChars);
    HeapFree(GetProcessHeap(), 0, utf8);
    return (wChars > 0) ? (wChars - 1) : 0;
}

AVIS_RICH_API int AVIS_CALL AvisRich_Clear(void* hSci) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    SendMessageA((HWND)hSci, SCI_CLEARALL, 0, 0);
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_SetReadOnly(void* hSci, int readOnly) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    SendMessageA((HWND)hSci, SCI_SETREADONLY, readOnly ? 1 : 0, 0);
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_Resize(void* hSci, int x, int y, int width, int height) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    return MoveWindow((HWND)hSci, x, y, width, height, TRUE) ? 1 : 0;
}
