#define WIN32_LEAN_AND_MEAN
#include <windows.h>

const char* Csv_SkipBom(const char* p) {
    if (!p) return "";
    if ((unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) {
        return p + 3;
    }
    return p;
}

// Advances *pp to the start of the next RFC-4180 record (respecting quoted newlines)
const char* Csv_NextRow(const char* p, const char** outRowEnd) {
    int inQuote = 0;
    const char* cur = p;
    while (*cur) {
        if (*cur == '"') {
            if (inQuote && *(cur + 1) == '"') {
                cur += 2;
                continue;
            }
            inQuote = !inQuote;
            cur++;
        } else if (!inQuote && (*cur == '\r' || *cur == '\n')) {
            if (outRowEnd) *outRowEnd = cur;
            if (*cur == '\r' && *(cur + 1) == '\n') return cur + 2;
            return cur + 1;
        } else {
            cur++;
        }
    }
    if (outRowEnd) *outRowEnd = cur;
    return cur;
}

// Reads a single field starting at *pp within [p, rowEnd), unescaping "" into outBuf
const char* Csv_ParseField(const char* p, const char* rowEnd, char* outBuf, int maxBytes, int* outLen) {
    int w = 0;
    if (p < rowEnd && *p == '"') {
        p++; // Skip opening quote
        while (p < rowEnd) {
            if (*p == '"') {
                if (p + 1 < rowEnd && *(p + 1) == '"') {
                    if (outBuf && w + 1 < maxBytes) outBuf[w] = '"';
                    w++;
                    p += 2;
                } else {
                    p++; // Closing quote
                    break;
                }
            } else {
                if (outBuf && w + 1 < maxBytes) outBuf[w] = *p;
                w++;
                p++;
            }
        }
        while (p < rowEnd && *p != ',') p++;
    } else {
        while (p < rowEnd && *p != ',') {
            if (outBuf && w + 1 < maxBytes) outBuf[w] = *p;
            w++;
            p++;
        }
    }
    if (outBuf && maxBytes > 0) {
        outBuf[w < maxBytes ? w : (maxBytes - 1)] = '\0';
    }
    if (outLen) *outLen = w;
    if (p < rowEnd && *p == ',') p++;
    return p;
}

int CsvParse_GetRowCount(const char* csvText) {
    if (!csvText || !csvText[0]) return 0;
    const char* p = Csv_SkipBom(csvText);
    int rows = 0;
    while (*p) {
        const char* rowEnd = NULL;
        const char* next = Csv_NextRow(p, &rowEnd);
        if (rowEnd > p || *next != '\0') rows++;
        p = next;
    }
    return rows;
}

int CsvParse_GetColCount(const char* csvText, int rowIndex) {
    if (!csvText || !csvText[0] || rowIndex < 0) return 0;
    const char* p = Csv_SkipBom(csvText);
    int r = 0;
    while (*p) {
        const char* rowEnd = NULL;
        const char* next = Csv_NextRow(p, &rowEnd);
        if (r == rowIndex) {
            if (rowEnd == p) return 0;
            int cols = 0;
            const char* f = p;
            for (;;) {
                int hadComma = 0;
                const char* after = Csv_ParseField(f, rowEnd, NULL, 0, NULL);
                if (after > f && *(after - 1) == ',') hadComma = 1;
                cols++;
                f = after;
                if (f >= rowEnd) {
                    if (hadComma) cols++;
                    break;
                }
            }
            return cols;
        }
        r++;
        p = next;
    }
    return 0;
}

int CsvParse_GetCell(const char* csvText, int rowIndex, int colIndex, char* outBuf, int maxBytes) {
    if (outBuf && maxBytes > 0) outBuf[0] = '\0';
    if (!csvText || !csvText[0] || rowIndex < 0 || colIndex < 0) return 0;

    const char* p = Csv_SkipBom(csvText);
    int r = 0;
    while (*p) {
        const char* rowEnd = NULL;
        const char* next = Csv_NextRow(p, &rowEnd);
        if (r == rowIndex) {
            int c = 0;
            const char* f = p;
            while (f <= rowEnd) {
                int len = 0;
                const char* after = Csv_ParseField(f, rowEnd, (c == colIndex) ? outBuf : NULL, (c == colIndex) ? maxBytes : 0, &len);
                if (c == colIndex) return len;
                if (after == f) break;
                f = after;
                c++;
            }
            return 0;
        }
        r++;
        p = next;
    }
    return 0;
}

int CsvParse_FindCol(const char* csvText, const char* colName) {
    if (!csvText || !csvText[0] || !colName || !colName[0]) return -1;
    int cols = CsvParse_GetColCount(csvText, 0);
    char cell[256] = {0};
    for (int c = 0; c < cols; c++) {
        CsvParse_GetCell(csvText, 0, c, cell, sizeof(cell));
        if (lstrcmpiA(cell, colName) == 0) return c;
    }
    return -1;
}
