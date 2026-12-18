#ifndef AVIS_JSON_H
#define AVIS_JSON_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_JSON_EXPORTS)
  #define AVIS_JSON_API __declspec(dllexport)
#else
  #define AVIS_JSON_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Validation & Formatting (In-Memory UTF-8)
AVIS_JSON_API int     AVIS_CALL AvisJson_Validate(const char* jsonText, char* outErrBuf, int maxErrBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_Format(const char* jsonText, int prettyPrint, char* outJsonBuf, int maxOutBytes);

// Path-Based Read (Supports dot & index paths e.g. "server.hosts[0].port")
AVIS_JSON_API int     AVIS_CALL AvisJson_GetStr(const char* jsonText, const char* path, const char* defVal, char* outBuf, int maxBytes);
AVIS_JSON_API int64_t AVIS_CALL AvisJson_GetInt(const char* jsonText, const char* path, int64_t defaultVal);
AVIS_JSON_API int     AVIS_CALL AvisJson_GetBool(const char* jsonText, const char* path, int defaultVal);
AVIS_JSON_API int     AVIS_CALL AvisJson_GetArrayCount(const char* jsonText, const char* arrayPath);
AVIS_JSON_API int     AVIS_CALL AvisJson_ListKeys(const char* jsonText, const char* objPath, char* outBuf, int maxBytes);

// Path-Based Mutations (Outputs Updated JSON String to outJsonBuf)
AVIS_JSON_API int     AVIS_CALL AvisJson_SetStr(const char* jsonText, const char* path, const char* value, char* outJsonBuf, int maxOutBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_SetInt(const char* jsonText, const char* path, int64_t value, char* outJsonBuf, int maxOutBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_SetBool(const char* jsonText, const char* path, int boolVal, char* outJsonBuf, int maxOutBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_SetRawJson(const char* jsonText, const char* path, const char* rawJsonValue, char* outJsonBuf, int maxOutBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_DeletePath(const char* jsonText, const char* path, char* outJsonBuf, int maxOutBytes);
AVIS_JSON_API int     AVIS_CALL AvisJson_MergePatch(const char* targetJson, const char* patchJson, char* outJsonBuf, int maxOutBytes);

#ifdef __cplusplus
}
#endif

#endif // AVIS_JSON_H
