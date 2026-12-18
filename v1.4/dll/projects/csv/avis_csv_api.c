#ifndef AVIS_CSV_EXPORTS
#define AVIS_CSV_EXPORTS
#endif
#include "avis_csv.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>

const char* Csv_SkipBom(const char* p);
const char* Csv_NextRow(const char* p, const char** outRowEnd);
const char* Csv_ParseField(const char* p, const char* rowEnd, char* outBuf, int maxBytes, int* outLen);
int         CsvParse_GetRowCount(const char* csvText);
int         CsvParse_GetColCount(const char* csvText, int rowIndex);
int         CsvParse_FindCol(const char* csvText, const char* colName);
int         CsvParse_GetCell(const char* csvText, int rowIndex, int colIndex, char* outBuf, int maxBytes);

static void PutRaw(char* dst, int max, int* w, const char* src, int len) {
    for (int i = 0; i < len && *w + 1 < max; i++) dst[(*w)++] = src[i];
}

static void PutEscapedCsvField(char* dst, int max, int* w, const char* val, int len) {
    int needsQuote = 0;
    for (int i = 0; i < len; i++) {
        char c = val[i];
        if (c == ',' || c == '"' || c == '\r' || c == '\n') {
            needsQuote = 1;
            break;
        }
    }
    if (!needsQuote) {
        PutRaw(dst, max, w, val, len);
        return;
    }
    if (*w + 1 < max) dst[(*w)++] = '"';
    for (int i = 0; i < len; i++) {
        if (val[i] == '"') {
            if (*w + 2 < max) { dst[(*w)++] = '"'; dst[(*w)++] = '"'; }
        } else {
            if (*w + 1 < max) dst[(*w)++] = val[i];
        }
    }
    if (*w + 1 < max) dst[(*w)++] = '"';
}

// --- Dimensions & Read Exports ---

AVIS_CSV_API int AVIS_CALL AvisCsv_GetRowCount(const char* csvText) {
    return CsvParse_GetRowCount(csvText);
}

AVIS_CSV_API int AVIS_CALL AvisCsv_GetColCount(const char* csvText, int rowIndex) {
    return CsvParse_GetColCount(csvText, rowIndex);
}

AVIS_CSV_API int AVIS_CALL AvisCsv_FindCol(const char* csvText, const char* colName) {
    return CsvParse_FindCol(csvText, colName);
}

AVIS_CSV_API int AVIS_CALL AvisCsv_GetCell(const char* csvText, int rowIndex, int colIndex, char* outBuf, int maxBytes) {
    return CsvParse_GetCell(csvText, rowIndex, colIndex, outBuf, maxBytes);
}

AVIS_CSV_API int AVIS_CALL AvisCsv_GetCellByName(const char* csvText, int rowIndex, const char* colName, char* outBuf, int maxBytes) {
    int col = CsvParse_FindCol(csvText, colName);
    if (col < 0) {
        if (outBuf && maxBytes > 0) outBuf[0] = '\0';
        return 0;
    }
    return CsvParse_GetCell(csvText, rowIndex, col, outBuf, maxBytes);
}

// --- Mutation Exports ---

AVIS_CSV_API int AVIS_CALL AvisCsv_SetCell(const char* csvText, int rowIndex, int colIndex, const char* newValue, char* outCsvBuf, int maxOutBytes) {
    if (!outCsvBuf || maxOutBytes <= 0) return 0;
    outCsvBuf[0] = '\0';
    if (!csvText || rowIndex < 0 || colIndex < 0) return 0;

    const char* p = Csv_SkipBom(csvText);
    const char* val = newValue ? newValue : "";
    int valLen = lstrlenA(val);
    int w = 0, r = 0;

    while (*p) {
        const char* rowEnd = NULL;
        const char* next = Csv_NextRow(p, &rowEnd);

        if (r == rowIndex) {
            int c = 0;
            const char* f = p;
            int totalCols = CsvParse_GetColCount(csvText, rowIndex);
            int targetCols = (colIndex >= totalCols) ? (colIndex + 1) : totalCols;

            for (c = 0; c < targetCols; c++) {
                if (c > 0 && w + 1 < maxOutBytes) outCsvBuf[w++] = ',';
                if (c == colIndex) {
                    PutEscapedCsvField(outCsvBuf, maxOutBytes, &w, val, valLen);
                    if (f < rowEnd) f = Csv_ParseField(f, rowEnd, NULL, 0, NULL);
                } else if (f < rowEnd) {
                    const char* fStart = f;
                    f = Csv_ParseField(f, rowEnd, NULL, 0, NULL);
                    int rawLen = (int)(f - fStart);
                    if (rawLen > 0 && *(f - 1) == ',') rawLen--;
                    PutRaw(outCsvBuf, maxOutBytes, &w, fStart, rawLen);
                }
            }
            if (w + 2 < maxOutBytes) { outCsvBuf[w++] = '\r'; outCsvBuf[w++] = '\n'; }
        } else {
            PutRaw(outCsvBuf, maxOutBytes, &w, p, (int)(rowEnd - p));
            if (rowEnd > p || *next != '\0') {
                if (w + 2 < maxOutBytes) { outCsvBuf[w++] = '\r'; outCsvBuf[w++] = '\n'; }
            }
        }
        r++;
        p = next;
    }

    outCsvBuf[w] = '\0';
    return w;
}

AVIS_CSV_API int AVIS_CALL AvisCsv_AddRow(const char* csvText, const char* pipeSeparatedFields, char* outCsvBuf, int maxOutBytes) {
    if (!outCsvBuf || maxOutBytes <= 0) return 0;
    outCsvBuf[0] = '\0';

    int w = 0;
    if (csvText && csvText[0]) {
        const char* p = Csv_SkipBom(csvText);
        int existingLen = lstrlenA(p);
        PutRaw(outCsvBuf, maxOutBytes, &w, p, existingLen);
        if (w > 0 && outCsvBuf[w - 1] != '\n') {
            if (w + 2 < maxOutBytes) { outCsvBuf[w++] = '\r'; outCsvBuf[w++] = '\n'; }
        }
    }

    if (pipeSeparatedFields) {
        const char* cur = pipeSeparatedFields;
        int col = 0;
        for (;;) {
            const char* bar = cur;
            while (*bar && *bar != '|') bar++;
            if (col > 0 && w + 1 < maxOutBytes) outCsvBuf[w++] = ',';
            PutEscapedCsvField(outCsvBuf, maxOutBytes, &w, cur, (int)(bar - cur));
            col++;
            if (*bar == '\0') break;
            cur = bar + 1;
        }
        if (w + 2 < maxOutBytes) { outCsvBuf[w++] = '\r'; outCsvBuf[w++] = '\n'; }
    }

    outCsvBuf[w] = '\0';
    return w;
}

AVIS_CSV_API int AVIS_CALL AvisCsv_DeleteRow(const char* csvText, int rowIndex, char* outCsvBuf, int maxOutBytes) {
    if (!outCsvBuf || maxOutBytes <= 0) return 0;
    outCsvBuf[0] = '\0';
    if (!csvText || rowIndex < 0) return 0;

    const char* p = Csv_SkipBom(csvText);
    int w = 0, r = 0;

    while (*p) {
        const char* rowEnd = NULL;
        const char* next = Csv_NextRow(p, &rowEnd);
        if (r != rowIndex) {
            PutRaw(outCsvBuf, maxOutBytes, &w, p, (int)(rowEnd - p));
            if (rowEnd > p || *next != '\0') {
                if (w + 2 < maxOutBytes) { outCsvBuf[w++] = '\r'; outCsvBuf[w++] = '\n'; }
            }
        }
        r++;
        p = next;
    }

    outCsvBuf[w] = '\0';
    return w;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}
