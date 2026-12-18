#define WIN32_LEAN_AND_MEAN
#include <windows.h>

static int IsSkippableLine(const char* s, int len) {
    int i = 0;
    while (i < len && (s[i] == ' ' || s[i] == '\t' || s[i] == '@')) i++;
    if (i >= len) return 1;
    if (i + 1 < len && s[i] == ':' && s[i + 1] == ':') return 1;
    if (i + 2 < len && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, s + i, 3, "rem", 3) == CSTR_EQUAL &&
        (i + 3 == len || s[i + 3] == ' ' || s[i + 3] == '\t')) return 1;
    return 0;
}

int DosFmt_PackOneLine(const char* script, char* out, int max) {
    if (!out || max <= 0) return 0;
    out[0] = '\0';
    if (!script || !script[0]) return 0;

    int w = 0, first = 1;
    const char* p = script;
    while (*p) {
        const char* st = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        int len = (int)(p - st), s = 0, e = len;
        while (s < len && (st[s] == ' ' || st[s] == '\t')) s++;
        while (e > s && (st[e - 1] == ' ' || st[e - 1] == '\t')) e--;

        int tLen = e - s;
        if (tLen > 0 && !IsSkippableLine(st + s, tLen)) {
            if (!(tLen == 9 && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + s, 9, "@echo off", 9) == CSTR_EQUAL)) {
                if (!first) {
                    if (w + 3 >= max) break;
                    out[w++] = ' '; out[w++] = '&'; out[w++] = ' ';
                }
                for (int k = s; k < e && w + 1 < max; k++) out[w++] = st[k];
                first = 0;
            }
        }
        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }
    out[w] = '\0';
    return w;
}

int DosFmt_Normalize(const char* script, char* out, int max) {
    if (!out || max <= 0) return 0;
    out[0] = '\0';
    if (!script || !script[0]) return 0;

    int w = 0;
    const char* hdr = "@echo off\r\n";
    if (CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, script, 9, "@echo off", 9) != CSTR_EQUAL) {
        for (int i = 0; hdr[i] && w + 1 < max; i++) out[w++] = hdr[i];
    }

    const char* p = script;
    while (*p) {
        const char* st = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        int len = (int)(p - st), s = 0, e = len;
        while (s < len && (st[s] == ' ' || st[s] == '\t')) s++;
        while (e > s && (st[e - 1] == ' ' || st[e - 1] == '\t')) e--;

        int tLen = e - s;
        if (tLen > 0 && !IsSkippableLine(st + s, tLen)) {
            if (w + tLen + 2 >= max) break;
            for (int k = s; k < e; k++) out[w++] = st[k];
            out[w++] = '\r'; out[w++] = '\n';
        }
        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }
    out[w] = '\0';
    return w;
}
