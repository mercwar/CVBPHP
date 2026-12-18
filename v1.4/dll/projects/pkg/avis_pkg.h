#ifndef AVIS_PKG_H
#define AVIS_PKG_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_PKG_EXPORTS)
  #define AVIS_PKG_API __declspec(dllexport)
#else
  #define AVIS_PKG_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

/* CAB Compression Modes */
#define AVIS_CAB_MSZIP 0
#define AVIS_CAB_LZX   1
#define AVIS_CAB_NONE  2

#ifdef __cplusplus
extern "C" {
#endif

// 1. CAB Compression, Extraction & Listing (avis_pkg_cab.c)
AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackDirW(const wchar_t* wSourceDir, const wchar_t* wOutCabPath, int compType, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackDirA(const char* utf8SourceDir, const char* utf8OutCabPath, int compType, char* outUtf8LogBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackFileW(const wchar_t* wSourceFile, const wchar_t* wOutCabPath, int compType, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_CabPackFileA(const char* utf8SourceFile, const char* utf8OutCabPath, int compType, char* outUtf8LogBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_CabExtractW(const wchar_t* wCabPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_CabExtractA(const char* utf8CabPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_CabListW(const wchar_t* wCabPath, wchar_t* outListBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_CabListA(const char* utf8CabPath, char* outUtf8ListBuf, int maxBytes);

// 2. ZIP / TAR / GZ Compression, Extraction & Listing (avis_pkg_zip.c)
AVIS_PKG_API int AVIS_CALL AvisPkg_ZipPackW(const wchar_t* wSourcePathOrDir, const wchar_t* wOutZipPath, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_ZipPackA(const char* utf8SourcePathOrDir, const char* utf8OutZipPath, char* outUtf8LogBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipExtractW(const wchar_t* wZipPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_ZipExtractA(const char* utf8ZipPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_ZipListW(const wchar_t* wZipPath, wchar_t* outListBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_ZipListA(const char* utf8ZipPath, char* outUtf8ListBuf, int maxBytes);

AVIS_PKG_API int AVIS_CALL AvisPkg_AutoExtractW(const wchar_t* wArchivePath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars);
AVIS_PKG_API int AVIS_CALL AvisPkg_AutoExtractA(const char* utf8ArchivePath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_PKG_H */
