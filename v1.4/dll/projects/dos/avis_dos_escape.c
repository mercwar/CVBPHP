#define WIN32_LEAN_AND_MEAN
#include <windows.h>

int DosEsc_QuoteArg(const char* raw, char* out, int max) {
    if (!out || max <= 0) return 0;
    out[0] = '\0';
    if (!raw) return 0;

    int w = 0;
    if (w + 1 < max) out[w++] = '"';
    for (const char* p = raw; *p; p++) {
        char c = *p;
        if (c == '"') {
            if (w + 2 >= max) break;
            out[w++] = '\\'; out[w++] = '"';
        } else if (c == '%') {
            if (w + 2 >= max) break;
            out[w++] = '%'; out[w++] = '%';
        } else if (c == '\r' || c == '\n') {
            if (w + 1 >= max) break;
            out[w++] = ' ';
        } else {
            if (w + 1 >= max) break;
            out[w++] = c;
        }
    }
    if (w + 1 < max) out[w++] = '"';
    out[w] = '\0';
    return w;
}

int DosEsc_CaretShell(const char* raw, char* out, int max) {
    if (!out || max <= 0) return 0;
    out[0] = '\0';
    if (!raw) return 0;

    int w = 0;
    for (const char* p = raw; *p; p++) {
        char c = *p;
        if (c == '%') {
            if (w + 2 >= max) break;
            out[w++] = '%'; out[w++] = '%';
        } else if (c == '^' || c == '&' || c == '|' || c == '<' || c == '>' || c == '(' || c == ')' || c == '!' || c == '"') {
            if (w + 2 >= max) break;
            out[w++] = '^'; out[w++] = c;
        } else if (c == '\r' || c == '\n') {
            if (w + 1 >= max) break;
            out[w++] = ' ';
        } else {
            if (w + 1 >= max) break;
            out[w++] = c;
        }
    }
    out[w] = '\0';
    return w;
}
