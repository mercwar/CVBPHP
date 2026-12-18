#ifndef AVIS_ZIP_H
#define AVIS_ZIP_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_ZIP_EXPORTS)
  #define AVIS_ZIP_API __declspec(dllexport)
#else
  #define AVIS_ZIP_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. Zlib / GZIP Memory & File Compression/Decompression (avis_zip_zlib.c)
AVIS_ZIP_API int      AVIS_CALL AvisZip_HasZlib(void);
AVIS_ZIP_API int      AVIS_CALL AvisZip_ZlibVersionA(char* outBuf, int maxBytes);
AVIS_ZIP_API uint32_t AVIS_CALL AvisZip_CompressBound(uint32_t srcLen);
AVIS_ZIP_API int      AVIS_CALL AvisZip_CompressBuffer(const void* srcBuf, uint32_t srcLen, void* dstBuf, uint32_t* inOutDstLen, int level);
AVIS_ZIP_API int      AVIS_CALL AvisZip_DecompressBuffer(const void* srcBuf, uint32_t srcLen, void* dstBuf, uint32_t* inOutDstLen);

AVIS_ZIP_API int      AVIS_CALL AvisZip_GzipFileW(const wchar_t* wSrcFile, const wchar_t* wOutGzFile, int level);
AVIS_ZIP_API int      AVIS_CALL AvisZip_GzipFileA(const char* utf8SrcFile, const char* utf8OutGzFile, int level);
AVIS_ZIP_API int      AVIS_CALL AvisZip_GunzipFileW(const wchar_t* wGzFile, const wchar_t* wOutFile);
AVIS_ZIP_API int      AVIS_CALL AvisZip_GunzipFileA(const char* utf8GzFile, const char* utf8OutFile);

// 2. Multi-File ZIP Archive Compression, Extraction & Listing (avis_zip_arch.c)
AVIS_ZIP_API int      AVIS_CALL AvisZip_PackW(const wchar_t* wSourcePathOrDir, const wchar_t* wOutZipPath, wchar_t* outLogBuf, int maxChars);
AVIS_ZIP_API int      AVIS_CALL AvisZip_PackA(const char* utf8SourcePathOrDir, const char* utf8OutZipPath, char* outUtf8LogBuf, int maxBytes);

AVIS_ZIP_API int      AVIS_CALL AvisZip_ExtractW(const wchar_t* wZipPath, const wchar_t* wOutDir, wchar_t* outLogBuf, int maxChars);
AVIS_ZIP_API int      AVIS_CALL AvisZip_ExtractA(const char* utf8ZipPath, const char* utf8OutDir, char* outUtf8LogBuf, int maxBytes);

AVIS_ZIP_API int      AVIS_CALL AvisZip_ListW(const wchar_t* wZipPath, wchar_t* outListBuf, int maxChars);
AVIS_ZIP_API int      AVIS_CALL AvisZip_ListA(const char* utf8ZipPath, char* outUtf8ListBuf, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_ZIP_H */
