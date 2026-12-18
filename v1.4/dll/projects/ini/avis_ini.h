#ifndef AVIS_INI_H
#define AVIS_INI_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_INI_EXPORTS)
  #define AVIS_INI_API __declspec(dllexport)
#else
  #define AVIS_INI_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// Read Values from Raw INI Text Buffer (UTF-8)
AVIS_INI_API int     AVIS_CALL AvisIni_GetStr(const char* iniText, const char* section, const char* key, const char* defVal, char* outBuf, int maxBytes);
AVIS_INI_API int32_t AVIS_CALL AvisIni_GetInt(const char* iniText, const char* section, const char* key, int32_t defaultVal);

// Set / Delete Keys & Sections (Outputs Updated INI Text to outIniBuf)
AVIS_INI_API int     AVIS_CALL AvisIni_SetStr(const char* iniText, const char* section, const char* key, const char* value, char* outIniBuf, int maxOutBytes);
AVIS_INI_API int     AVIS_CALL AvisIni_SetInt(const char* iniText, const char* section, const char* key, int32_t value, char* outIniBuf, int maxOutBytes);
AVIS_INI_API int     AVIS_CALL AvisIni_DeleteKey(const char* iniText, const char* section, const char* key, char* outIniBuf, int maxOutBytes);
AVIS_INI_API int     AVIS_CALL AvisIni_DeleteSection(const char* iniText, const char* section, char* outIniBuf, int maxOutBytes);

// Enumerate Sections & Keys (Newline-Delimited "\n" Lists)
AVIS_INI_API int     AVIS_CALL AvisIni_ListSections(const char* iniText, char* outBuf, int maxBytes);
AVIS_INI_API int     AVIS_CALL AvisIni_ListKeys(const char* iniText, const char* section, char* outBuf, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif // AVIS_INI_H
