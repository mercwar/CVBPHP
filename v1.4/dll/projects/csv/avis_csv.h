#ifndef AVIS_CSV_H
#define AVIS_CSV_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_CSV_EXPORTS)
  #define AVIS_CSV_API __declspec(dllexport)
#else
  #define AVIS_CSV_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Dimensions & Header Lookup (Pure In-Memory CSV Text)
AVIS_CSV_API int AVIS_CALL AvisCsv_GetRowCount(const char* csvText);
AVIS_CSV_API int AVIS_CALL AvisCsv_GetColCount(const char* csvText, int rowIndex);
AVIS_CSV_API int AVIS_CALL AvisCsv_FindCol(const char* csvText, const char* colName);

// Cell Read (By Index or Header Name)
AVIS_CSV_API int AVIS_CALL AvisCsv_GetCell(const char* csvText, int rowIndex, int colIndex, char* outBuf, int maxBytes);
AVIS_CSV_API int AVIS_CALL AvisCsv_GetCellByName(const char* csvText, int rowIndex, const char* colName, char* outBuf, int maxBytes);

// Cell & Row Mutations (Outputs Updated CSV Text to outCsvBuf)
AVIS_CSV_API int AVIS_CALL AvisCsv_SetCell(const char* csvText, int rowIndex, int colIndex, const char* newValue, char* outCsvBuf, int maxOutBytes);
AVIS_CSV_API int AVIS_CALL AvisCsv_AddRow(const char* csvText, const char* pipeSeparatedFields, char* outCsvBuf, int maxOutBytes);
AVIS_CSV_API int AVIS_CALL AvisCsv_DeleteRow(const char* csvText, int rowIndex, char* outCsvBuf, int maxOutBytes);

#ifdef __cplusplus
}
#endif

#endif // AVIS_CSV_H
