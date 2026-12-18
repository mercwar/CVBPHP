#ifndef AVIS_INI_EXPORTS
#define AVIS_INI_EXPORTS
#endif
#include "avis_ini.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

int     IniParse_GetStr(const char* iniText, const char* section, const char* key, const char* defVal, char* outBuf, int maxBytes);
int32_t IniParse_GetInt(const char* iniText, const char* section, const char* key, int32_t defaultVal);
int     IniParse_ListSections(const char* iniText, char* outBuf, int maxBytes);
int     IniParse_ListKeys(const char* iniText, const char* section, char* outBuf, int maxBytes);

static void TrimSpan(const char* start, const char* end, const char** outS, const char** outE) {
    while (start < end && (*start == ' ' || *start == '\t')) start++;
    while (end > start && (*(end - 1) == ' ' || *(end - 1) == '\t')) end--;
    *outS = start;
    *outE = end;
}

static int SpanEqualsI(const char* s, const char* e, const char* target) {
    if (!target) return 0;
    int tLen = lstrlenA(target);
    if ((int)(e - s) != tLen) return 0;
    return (CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, s, tLen, target, tLen) == CSTR_EQUAL);
}

static void PutBytes(char* dst, int max, int* w, const char* src, int len) {
    for (int i = 0; i < len && *w + 1 < max; i++) dst[(*w)++] = src[i];
}

static void PutStr(char* dst, int max, int* w, const char* s) {
    if (!s) return;
    PutBytes(dst, max, w, s, lstrlenA(s));
}

// Mode: 0 = SetKey, 1 = DeleteKey, 2 = DeleteSection
static int TransformIni(const char* iniText, const char* section, const char* key, const char* value, int mode, char* outBuf, int maxOut) {
    if (!outBuf || maxOut <= 0) return 0;
    outBuf[0] = '\0';
    if (!section || !section[0]) return 0;

    int w = 0;
    int inTargetSec = 0;
    int secFound = 0;
    int keyHandled = 0;

    const char* p = iniText ? iniText : "";
    if ((unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) p += 3;

    while (*p) {
        const char* lineS = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        const char* lineE = p;
        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;

        const char* s = NULL;
        const char* e = NULL;
        TrimSpan(lineS, lineE, &s, &e);

        int isHeader = (s < e && *s == '[' && *(e - 1) == ']');
        if (isHeader) {
            if (inTargetSec && mode == 0 && !keyHandled) {
                PutStr(outBuf, maxOut, &w, key);
                PutStr(outBuf, maxOut, &w, "=");
                PutStr(outBuf, maxOut, &w, value ? value : "");
                PutStr(outBuf, maxOut, &w, "\r\n");
                keyHandled = 1;
            }
            const char* secS = NULL;
            const char* secE = NULL;
            TrimSpan(s + 1, e - 1, &secS, &secE);
            inTargetSec = SpanEqualsI(secS, secE, section);
            if (inTargetSec) {
                secFound = 1;
                if (mode == 2) continue; // Skip target section header
            }
            PutBytes(outBuf, maxOut, &w, lineS, (int)(lineE - lineS));
            PutStr(outBuf, maxOut, &w, "\r\n");
            continue;
        }

        if (inTargetSec && mode == 2) {
            continue; // Skip all lines inside deleted section
        }

        if (inTargetSec && s < e && *s != ';' && *s != '#') {
            const char* eq = s;
            while (eq < e && *eq != '=') eq++;
            if (eq < e) {
                const char* kS = NULL;
                const char* kE = NULL;
                TrimSpan(s, eq, &kS, &kE);
                if (SpanEqualsI(kS, kE, key)) {
                    keyHandled = 1;
                    if (mode == 0) {
                        PutStr(outBuf, maxOut, &w, key);
                        PutStr(outBuf, maxOut, &w, "=");
                        PutStr(outBuf, maxOut, &w, value ? value : "");
                        PutStr(outBuf, maxOut, &w, "\r\n");
                    }
                    continue; // Replaced or deleted key
                }
            }
        }

        PutBytes(outBuf, maxOut, &w, lineS, (int)(lineE - lineS));
        PutStr(outBuf, maxOut, &w, "\r\n");
    }

    if (mode == 0 && !keyHandled) {
        if (!secFound) {
            if (w > 0) PutStr(outBuf, maxOut, &w, "\r\n");
            PutStr(outBuf, maxOut, &w, "[");
            PutStr(outBuf, maxOut, &w, section);
            PutStr(outBuf, maxOut, &w, "]\r\n");
        }
        PutStr(outBuf, maxOut, &w, key);
        PutStr(outBuf, maxOut, &w, "=");
        PutStr(outBuf, maxOut, &w, value ? value : "");
        PutStr(outBuf, maxOut, &w, "\r\n");
    }

    outBuf[w] = '\0';
    return w;
}

// --- Exported API ---

AVIS_INI_API int AVIS_CALL AvisIni_GetStr(const char* iniText, const char* section, const char* key, const char* defVal, char* outBuf, int maxBytes) {
    return IniParse_GetStr(iniText, section, key, defVal, outBuf, maxBytes);
}

AVIS_INI_API int32_t AVIS_CALL AvisIni_GetInt(const char* iniText, const char* section, const char* key, int32_t defaultVal) {
    return IniParse_GetInt(iniText, section, key, defaultVal);
}

AVIS_INI_API int AVIS_CALL AvisIni_SetStr(const char* iniText, const char* section, const char* key, const char* value, char* outIniBuf, int maxOutBytes) {
    if (!key || !key[0]) return 0;
    return TransformIni(iniText, section, key, value, 0, outIniBuf, maxOutBytes);
}

AVIS_INI_API int AVIS_CALL AvisIni_SetInt(const char* iniText, const char* section, const char* key, int32_t value, char* outIniBuf, int maxOutBytes) {
    if (!key || !key[0]) return 0;
    char num[32] = {0};
    wsprintfA(num, "%d", (int)value);
    return TransformIni(iniText, section, key, num, 0, outIniBuf, maxOutBytes);
}

AVIS_INI_API int AVIS_CALL AvisIni_DeleteKey(const char* iniText, const char* section, const char* key, char* outIniBuf, int maxOutBytes) {
    if (!key || !key[0]) return 0;
    return TransformIni(iniText, section, key, NULL, 1, outIniBuf, maxOutBytes);
}

AVIS_INI_API int AVIS_CALL AvisIni_DeleteSection(const char* iniText, const char* section, char* outIniBuf, int maxOutBytes) {
    return TransformIni(iniText, section, NULL, NULL, 2, outIniBuf, maxOutBytes);
}

AVIS_INI_API int AVIS_CALL AvisIni_ListSections(const char* iniText, char* outBuf, int maxBytes) {
    return IniParse_ListSections(iniText, outBuf, maxBytes);
}

AVIS_INI_API int AVIS_CALL AvisIni_ListKeys(const char* iniText, const char* section, char* outBuf, int maxBytes) {
    return IniParse_ListKeys(iniText, section, outBuf, maxBytes);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}
