#ifndef AVIS_RICH_EXPORTS
#define AVIS_RICH_EXPORTS
#endif
#include "avis_rich.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

#define SCI_STYLECLEARALL   2050
#define SCI_STYLESETFORE    2051
#define SCI_STYLESETBACK    2052
#define SCI_STYLESETBOLD    2053
#define SCI_STYLESETSIZE    2055
#define SCI_STYLESETFONT    2056
#define SCI_SETSELBACK      2067
#define SCI_SETCARETFORE    2069
#define SCI_SETCARETWIDTH   2188
#define SCI_SETMARGINTYPEN  2240
#define SCI_SETMARGINWIDTHN 2242
#define SCI_SETWRAPMODE     2268
#define SCI_SETCODEPAGE     2037
#define SCI_SETILEXER       4033

#define SC_CP_UTF8          65001
#define SC_WRAP_WORD        1
#define SC_MARGIN_NUMBER    1
#define STYLE_DEFAULT       32
#define STYLE_LINENUMBER    33

void* RichEngine_CreateLexer(const char* name);

AVIS_RICH_API int AVIS_CALL AvisRich_SetLexerA(void* hSci, const char* utf8LexerName) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    void* pLexer = RichEngine_CreateLexer(utf8LexerName);
    if (!pLexer) return 0;
    SendMessageA((HWND)hSci, SCI_SETILEXER, 0, (LPARAM)pLexer);
    return 1;
}

AVIS_RICH_API int AVIS_CALL AvisRich_SetLexerW(void* hSci, const wchar_t* wLexerName) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    char lexerName[128] = "avis";
    if (wLexerName && wLexerName[0]) {
        WideCharToMultiByte(CP_UTF8, 0, wLexerName, -1, lexerName, sizeof(lexerName), NULL, NULL);
    }
    return AvisRich_SetLexerA(hSci, lexerName);
}

AVIS_RICH_API int AVIS_CALL AvisRich_ApplyDarkTheme(void* hSci, int fontSizePt, int showLineNumbers) {
    if (!hSci || !IsWindow((HWND)hSci)) return 0;
    HWND hwnd = (HWND)hSci;
    int pt = (fontSizePt > 0) ? fontSizePt : 11;

    SendMessageA(hwnd, SCI_SETCODEPAGE, SC_CP_UTF8, 0);
    SendMessageA(hwnd, SCI_SETWRAPMODE, SC_WRAP_WORD, 0);

    SendMessageA(hwnd, SCI_STYLESETFORE, STYLE_DEFAULT, 0x00F5ECE6);
    SendMessageA(hwnd, SCI_STYLESETBACK, STYLE_DEFAULT, 0x001E1612);
    SendMessageA(hwnd, SCI_STYLESETFONT, STYLE_DEFAULT, (LPARAM)"Consolas");
    SendMessageA(hwnd, SCI_STYLESETSIZE, STYLE_DEFAULT, (LPARAM)pt);
    SendMessageA(hwnd, SCI_STYLECLEARALL, 0, 0);

    SendMessageA(hwnd, SCI_SETCARETFORE, 0x00FFE500, 0);
    SendMessageA(hwnd, SCI_SETCARETWIDTH, 2, 0);
    SendMessageA(hwnd, SCI_SETSELBACK, 1, 0x0057402E);

    SendMessageA(hwnd, SCI_STYLESETFORE, 1, 0x009BFA54);
    SendMessageA(hwnd, SCI_STYLESETBOLD, 1, 1);
    SendMessageA(hwnd, SCI_STYLESETFORE, 2, 0x00FFAA38);
    SendMessageA(hwnd, SCI_STYLESETBOLD, 2, 1);
    SendMessageA(hwnd, SCI_STYLESETFORE, 3, 0x006CE0FF);
    SendMessageA(hwnd, SCI_STYLESETFORE, 4, 0x00F898C0);
    SendMessageA(hwnd, SCI_STYLESETFORE, 5, 0x008A9A68);
    SendMessageA(hwnd, SCI_STYLESETFORE, 6, 0x0078D8FF);

    SendMessageA(hwnd, SCI_SETMARGINTYPEN, 0, SC_MARGIN_NUMBER);
    SendMessageA(hwnd, SCI_SETMARGINWIDTHN, 0, showLineNumbers ? 44 : 0);
    SendMessageA(hwnd, SCI_STYLESETFORE, STYLE_LINENUMBER, 0x008899AA);
    SendMessageA(hwnd, SCI_STYLESETBACK, STYLE_LINENUMBER, 0x0016100C);

    SendMessageA(hwnd, SCI_SETMARGINWIDTHN, 1, 0);
    SendMessageA(hwnd, SCI_SETMARGINWIDTHN, 2, 0);

    return 1;
}
