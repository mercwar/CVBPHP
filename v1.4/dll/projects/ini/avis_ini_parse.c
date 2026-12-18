#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>

static int IsSpace(char c) {
    return (c == ' ' || c == '\t');
}

static void TrimSpan(const char* start, const char* end, const char** outS, const char** outE) {
    while (start < end && IsSpace(*start)) start++;
    while (end > start && IsSpace(*(end - 1))) end--;
    *outS = start;
    *outE = end;
}

static int SpanEqualsI(const char* s, const char* e, const char* target) {
    if (!target) return 0;
    int tLen = lstrlenA(target);
    if ((int)(e - s) != tLen) return 0;
    return (CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, s, tLen, target, tLen) == CSTR_EQUAL);
}

int IniParse_GetStr(const char* iniText, const char* section, const char* key, const char* defVal, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!iniText || !section || !key) {
        if (defVal) lstrcpynA(outBuf, defVal, maxBytes);
        return lstrlenA(outBuf);
    }

    const char* p = iniText;
    if ((unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) p += 3;

    int inTargetSec = (section[0] == '\0') ? 1 : 0;

    while (*p) {
        const char* lineS = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        const char* lineE = p;

        const char* s = NULL;
        const char* e = NULL;
        TrimSpan(lineS, lineE, &s, &e);

        if (s < e && *s != ';' && *s != '#') {
            if (*s == '[' && *(e - 1) == ']') {
                const char* secS = NULL;
                const char* secE = NULL;
                TrimSpan(s + 1, e - 1, &secS, &secE);
                inTargetSec = SpanEqualsI(secS, secE, section);
            } else if (inTargetSec) {
                const char* eq = s;
                while (eq < e && *eq != '=') eq++;
                if (eq < e) {
                    const char* kS = NULL;
                    const char* kE = NULL;
                    TrimSpan(s, eq, &kS, &kE);
                    if (SpanEqualsI(kS, kE, key)) {
                        const char* vS = NULL;
                        const char* vE = NULL;
                        TrimSpan(eq + 1, e, &vS, &vE);
                        if (vE - vS >= 2 && ((*vS == '"' && *(vE - 1) == '"') || (*vS == '\'' && *(vE - 1) == '\''))) {
                            vS++;
                            vE--;
                        }
                        int len = (int)(vE - vS);
                        if (len >= maxBytes) len = maxBytes - 1;
                        if (len > 0) CopyMemory(outBuf, vS, (size_t)len);
                        outBuf[len > 0 ? len : 0] = '\0';
                        return len > 0 ? len : 0;
                    }
                }
            }
        }

        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }

    if (defVal) lstrcpynA(outBuf, defVal, maxBytes);
    return lstrlenA(outBuf);
}

int32_t IniParse_GetInt(const char* iniText, const char* section, const char* key, int32_t defaultVal) {
    char buf[64] = {0};
    IniParse_GetStr(iniText, section, key, "", buf, sizeof(buf));
    if (!buf[0]) return defaultVal;

    const char* p = buf;
    int neg = 0;
    if (*p == '-') { neg = 1; p++; }
    else if (*p == '+') { p++; }

    if (*p < '0' || *p > '9') return defaultVal;

    int64_t val = 0;
    while (*p >= '0' && *p <= '9') {
        val = (val * 10) + (*p - '0');
        p++;
    }
    return (int32_t)(neg ? -val : val);
}

int IniParse_ListSections(const char* iniText, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!iniText) return 0;

    const char* p = iniText;
    if ((unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) p += 3;

    int w = 0, count = 0;
    while (*p) {
        const char* lineS = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        const char* lineE = p;

        const char* s = NULL;
        const char* e = NULL;
        TrimSpan(lineS, lineE, &s, &e);

        if (s < e && *s == '[' && *(e - 1) == ']') {
            const char* secS = NULL;
            const char* secE = NULL;
            TrimSpan(s + 1, e - 1, &secS, &secE);
            int len = (int)(secE - secS);
            if (len > 0) {
                if (count > 0 && w + 1 < maxBytes) outBuf[w++] = '\n';
                for (int i = 0; i < len && w + 1 < maxBytes; i++) outBuf[w++] = secS[i];
                count++;
            }
        }

        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }
    outBuf[w] = '\0';
    return count;
}

int IniParse_ListKeys(const char* iniText, const char* section, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!iniText || !section) return 0;

    const char* p = iniText;
    if ((unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) p += 3;

    int inTargetSec = (section[0] == '\0') ? 1 : 0;
    int w = 0, count = 0;

    while (*p) {
        const char* lineS = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        const char* lineE = p;

        const char* s = NULL;
        const char* e = NULL;
        TrimSpan(lineS, lineE, &s, &e);

        if (s < e && *s != ';' && *s != '#') {
            if (*s == '[' && *(e - 1) == ']') {
                const char* secS = NULL;
                const char* secE = NULL;
                TrimSpan(s + 1, e - 1, &secS, &secE);
                inTargetSec = SpanEqualsI(secS, secE, section);
            } else if (inTargetSec) {
                const char* eq = s;
                while (eq < e && *eq != '=') eq++;
                if (eq < e) {
                    const char* kS = NULL;
                    const char* kE = NULL;
                    TrimSpan(s, eq, &kS, &kE);
                    int len = (int)(kE - kS);
                    if (len > 0) {
                        if (count > 0 && w + 1 < maxBytes) outBuf[w++] = '\n';
                        for (int i = 0; i < len && w + 1 < maxBytes; i++) outBuf[w++] = kS[i];
                        count++;
                    }
                }
            }
        }

        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }
    outBuf[w] = '\0';
    return count;
}
