#define WIN32_LEAN_AND_MEAN
#include <windows.h>

static void SetDiagLine(char* out, int max, const char* msg, int line) {
    if (!out || max <= 0) return;
    char buf[192] = {0};
    lstrcpynA(buf, msg, sizeof(buf));
    char rev[16] = {0}, num[16] = {0};
    int n = line, r = 0, k = 0;
    if (n <= 0) rev[r++] = '0';
    while (n > 0 && r < 15) { rev[r++] = (char)('0' + (n % 10)); n /= 10; }
    while (r > 0) num[k++] = rev[--r];
    lstrcatA(buf, num);
    lstrcpynA(out, buf, max);
}

static int IsCommentOrBlank(const char* s, int len) {
    int i = 0;
    while (i < len && (s[i] == ' ' || s[i] == '\t' || s[i] == '@')) i++;
    if (i >= len) return 1;
    if (i + 1 < len && s[i] == ':' && s[i + 1] == ':') return 1;
    if (i + 2 < len && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, s + i, 3, "rem", 3) == CSTR_EQUAL &&
        (i + 3 == len || s[i + 3] == ' ' || s[i + 3] == '\t')) return 1;
    return 0;
}

static int LabelExists(const char* script, const char* target, int targetLen) {
    if (targetLen == 3 && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, target, 3, "eof", 3) == CSTR_EQUAL) return 1;
    const char* p = script;
    while (*p) {
        const char* st = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        int len = (int)(p - st), i = 0;
        while (i < len && (st[i] == ' ' || st[i] == '\t')) i++;
        if (i < len && st[i] == ':' && (i + 1 >= len || st[i + 1] != ':')) {
            int lblStart = i + 1, lblEnd = lblStart;
            while (lblEnd < len && st[lblEnd] != ' ' && st[lblEnd] != '\t') lblEnd++;
            if ((lblEnd - lblStart) == targetLen &&
                CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + lblStart, targetLen, target, targetLen) == CSTR_EQUAL) {
                return 1;
            }
        }
        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }
    return 0;
}

int DosLint_Validate(const char* script, char* outDiag, int maxDiag) {
    if (outDiag && maxDiag > 0) outDiag[0] = '\0';
    if (!script || !script[0]) {
        if (outDiag && maxDiag > 0) lstrcpynA(outDiag, "ERROR: Empty batch script", maxDiag);
        return 0;
    }

    int line = 1, parens = 0, setlocal = 0, endlocal = 0, delayed = 0, pctInsideParenWarn = 0;
    const char* p = script;

    while (*p) {
        const char* st = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        int len = (int)(p - st);

        if (!IsCommentOrBlank(st, len)) {
            int i = 0;
            while (i < len && (st[i] == ' ' || st[i] == '\t' || st[i] == '@')) i++;

            if (i + 8 <= len && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + i, 8, "setlocal", 8) == CSTR_EQUAL) {
                setlocal++;
                for (int k = i; k + 22 <= len; k++) {
                    if (CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + k, 22, "enabledelayedexpansion", 22) == CSTR_EQUAL) delayed = 1;
                }
            } else if (i + 8 <= len && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + i, 8, "endlocal", 8) == CSTR_EQUAL) {
                endlocal++;
                delayed = 0;
            }

            if (i + 5 <= len && CompareStringA(LOCALE_INVARIANT, NORM_IGNORECASE, st + i, 4, "goto", 4) == CSTR_EQUAL &&
                (st[i + 4] == ' ' || st[i + 4] == '\t' || st[i + 4] == ':')) {
                int g = i + 4;
                while (g < len && (st[g] == ' ' || st[g] == '\t' || st[g] == ':')) g++;
                int gEnd = g;
                while (gEnd < len && st[gEnd] != ' ' && st[gEnd] != '\t' && st[gEnd] != ')') gEnd++;
                if (gEnd > g && !LabelExists(script, st + g, gEnd - g)) {
                    SetDiagLine(outDiag, maxDiag, "ERROR: Missing GOTO target label on line ", line);
                    return 0;
                }
            }

            int inQuote = 0;
            for (int k = i; k < len; k++) {
                char c = st[k];
                if (c == '^' && k + 1 < len) { k++; continue; }
                if (c == '"') { inQuote = !inQuote; continue; }
                if (!inQuote) {
                    if (c == '(') parens++;
                    else if (c == ')') {
                        if (--parens < 0) {
                            SetDiagLine(outDiag, maxDiag, "ERROR: Unmatched ')' on line ", line);
                            return 0;
                        }
                    } else if (c == '%' && parens > 0 && !delayed && k + 2 < len && st[k + 1] != '%' && st[k + 1] != '~') {
                        pctInsideParenWarn = line;
                    }
                }
            }
            if (inQuote) {
                SetDiagLine(outDiag, maxDiag, "ERROR: Unclosed '\"' quote on line ", line);
                return 0;
            }
        }

        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
        line++;
    }

    if (parens != 0) {
        if (outDiag && maxDiag > 0) lstrcpynA(outDiag, "ERROR: Unclosed '(' block in batch script", maxDiag);
        return 0;
    }
    if (setlocal != endlocal) {
        if (outDiag && maxDiag > 0) lstrcpynA(outDiag, "WARN: Mismatched SETLOCAL / ENDLOCAL count", maxDiag);
    } else if (pctInsideParenWarn > 0) {
        SetDiagLine(outDiag, maxDiag, "WARN: %VAR% inside (...) without EnableDelayedExpansion on line ", pctInsideParenWarn);
    } else if (outDiag && maxDiag > 0) {
        lstrcpynA(outDiag, "OK", maxDiag);
    }
    return 1;
}