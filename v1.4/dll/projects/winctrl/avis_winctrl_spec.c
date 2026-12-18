#ifndef AVIS_WINCTRL_EXPORTS
#define AVIS_WINCTRL_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include "avis_winctrl.h"

wchar_t* WinCtrl_ToWide(const char* utf8);
void     WinCtrl_Free(void* p);
int      WinCtrl_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);

typedef struct _SPEC_ENTRY {
    wchar_t id[64];
    void*   hwnd;
} SPEC_ENTRY;

static int ParseIntW(const wchar_t* s) {
    if (!s || !s[0]) return 0;
    int sign = 1, val = 0;
    if (*s == L'-') { sign = -1; s++; }
    while (*s >= L'0' && *s <= L'9') {
        val = (val * 10) + (*s - L'0');
        s++;
    }
    return val * sign;
}

static uint32_t ParseHexOrDecW(const wchar_t* s) {
    if (!s || !s[0]) return 0;
    if (s[0] == L'0' && (s[1] == L'x' || s[1] == L'X')) {
        uint32_t v = 0;
        s += 2;
        while (*s) {
            wchar_t c = *s++;
            if (c >= L'0' && c <= L'9') v = (v << 4) | (uint32_t)(c - L'0');
            else if (c >= L'a' && c <= L'f') v = (v << 4) | (uint32_t)(c - L'a' + 10);
            else if (c >= L'A' && c <= L'F') v = (v << 4) | (uint32_t)(c - L'A' + 10);
            else break;
        }
        return v;
    }
    return (uint32_t)ParseIntW(s);
}

static void* LookupEntry(SPEC_ENTRY* table, int count, const wchar_t* id, void* fallback) {
    if (!id || !id[0] || lstrcmpiW(id, L"ROOT") == 0 || lstrcmpiW(id, L"NONE") == 0) return fallback;
    for (int i = 0; i < count; i++) {
        if (lstrcmpiW(table[i].id, id) == 0) return table[i].hwnd;
    }
    return fallback;
}

/* Spec line format: TYPE|PARENT_ID|ID|X|Y|W|H|TEXT|EXTRA_STYLE_HEX */
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_BuildFromSpecW(void* hDefaultParent, const wchar_t* wSpecData, wchar_t* outIdHwndMap, int maxChars) {
    if (outIdHwndMap && maxChars > 0) outIdHwndMap[0] = L'\0';
    if (!wSpecData || !wSpecData[0]) return 0;

    SPEC_ENTRY entries[256];
    ZeroMemory(entries, sizeof(entries));
    int entryCount = 0;
    int mapPos = 0;

    const wchar_t* p = wSpecData;
    while (*p) {
        while (*p == L'\r' || *p == L'\n' || *p == L' ' || *p == L'\t') p++;
        if (!*p) break;

        const wchar_t* lineEnd = p;
        while (*lineEnd && *lineEnd != L'\r' && *lineEnd != L'\n') lineEnd++;

        if (*p == L'#' || *p == L';') {
            p = lineEnd;
            continue;
        }

        wchar_t cols[9][256];
        ZeroMemory(cols, sizeof(cols));
        int colIdx = 0;
        const wchar_t* seg = p;

        for (const wchar_t* scan = p; scan <= lineEnd; scan++) {
            if (scan == lineEnd || *scan == L'|') {
                if (colIdx < 9) {
                    int len = (int)(scan - seg);
                    if (len > 255) len = 255;
                    if (len > 0) CopyMemory(cols[colIdx], seg, (size_t)len * sizeof(wchar_t));
                    colIdx++;
                }
                seg = scan + 1;
            }
        }

        if (colIdx >= 3) {
            const wchar_t* typeStr   = cols[0];
            const wchar_t* parentId  = cols[1];
            const wchar_t* idStr     = cols[2];
            int x                    = (colIdx >= 4) ? ParseIntW(cols[3]) : 0;
            int y                    = (colIdx >= 5) ? ParseIntW(cols[4]) : 0;
            int w                    = (colIdx >= 6) ? ParseIntW(cols[5]) : 120;
            int h                    = (colIdx >= 7) ? ParseIntW(cols[6]) : 28;
            const wchar_t* textStr   = (colIdx >= 8) ? cols[7] : L"";
            uint32_t extraStyle      = (colIdx >= 9) ? ParseHexOrDecW(cols[8]) : 0;

            void* hParent = LookupEntry(entries, entryCount, parentId, hDefaultParent);
            int numericId = ParseIntW(idStr);
            void* hCreated = NULL;

            if (lstrcmpiW(typeStr, L"MDIFRAME") == 0) {
                hCreated = AvisWinCtrl_CreateMdiFrameW(textStr, x, y, w, h, NULL, (int)extraStyle);
            } else if (lstrcmpiW(typeStr, L"MDICLIENT") == 0) {
                hCreated = AvisWinCtrl_CreateMdiClient(hParent, NULL, numericId > 0 ? numericId : 5000, x, y, w, h);
            } else if (lstrcmpiW(typeStr, L"MDICHILD") == 0) {
                hCreated = AvisWinCtrl_CreateMdiChildW(hParent, textStr, x, y, w, h, (int)extraStyle);
            } else if (lstrcmpiW(typeStr, L"WINDOW") == 0) {
                hCreated = AvisWinCtrl_CreateWindowW(hParent, numericId, textStr, x, y, w, h, extraStyle, 0);
            } else {
                hCreated = AvisWinCtrl_CreateControlW(hParent, typeStr, numericId, textStr, x, y, w, h, extraStyle);
            }

            if (hCreated && entryCount < 256) {
                lstrcpynW(entries[entryCount].id, idStr, 64);
                entries[entryCount].hwnd = hCreated;
                entryCount++;

                if (outIdHwndMap && maxChars > 0) {
                    wchar_t lineBuf[128] = {0};
                    wsprintfW(lineBuf, L"%s=0x%llX\n", idStr, (unsigned long long)(uintptr_t)hCreated);
                    int lLen = lstrlenW(lineBuf);
                    if (mapPos + lLen < maxChars - 1) {
                        lstrcpyW(outIdHwndMap + mapPos, lineBuf);
                        mapPos += lLen;
                    }
                }
            }
        }

        p = lineEnd;
    }

    return entryCount;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_BuildFromSpecA(void* hDefaultParent, const char* utf8SpecData, char* outUtf8Map, int maxBytes) {
    if (outUtf8Map && maxBytes > 0) outUtf8Map[0] = '\0';
    wchar_t* wSpec = WinCtrl_ToWide(utf8SpecData);
    if (!wSpec) return 0;

    wchar_t* wMap = (outUtf8Map && maxBytes > 0)
        ? (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t))
        : NULL;

    int count = AvisWinCtrl_BuildFromSpecW(hDefaultParent, wSpec, wMap, maxBytes);
    if (wMap && outUtf8Map && maxBytes > 0) {
        WinCtrl_ToUtf8(wMap, outUtf8Map, maxBytes);
    }

    WinCtrl_Free(wMap);
    WinCtrl_Free(wSpec);
    return count;
}