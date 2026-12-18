#ifndef AVIS_FIO_H
#define AVIS_FIO_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_FIO_EXPORTS)
  #define AVIS_FIO_API __declspec(dllexport)
#else
  #define AVIS_FIO_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

typedef uint64_t AVIS_FILE_HANDLE;

#ifdef __cplusplus
extern "C" {
#endif

// 1. Handle-Based File Streaming (avis_fio_stream.c)
AVIS_FIO_API AVIS_FILE_HANDLE AVIS_CALL AvisFio_OpenReadW(const wchar_t* wFilePath);
AVIS_FIO_API AVIS_FILE_HANDLE AVIS_CALL AvisFio_OpenReadA(const char* utf8FilePath);
AVIS_FIO_API AVIS_FILE_HANDLE AVIS_CALL AvisFio_OpenWriteW(const wchar_t* wFilePath, int appendMode);
AVIS_FIO_API AVIS_FILE_HANDLE AVIS_CALL AvisFio_OpenWriteA(const char* utf8FilePath, int appendMode);
AVIS_FIO_API uint64_t         AVIS_CALL AvisFio_GetSize(AVIS_FILE_HANDLE hFile);
AVIS_FIO_API int64_t          AVIS_CALL AvisFio_Seek(AVIS_FILE_HANDLE hFile, int64_t offset, int origin);
AVIS_FIO_API uint32_t         AVIS_CALL AvisFio_ReadBytes(AVIS_FILE_HANDLE hFile, void* outBuf, uint32_t bytesToRead);
AVIS_FIO_API uint32_t         AVIS_CALL AvisFio_WriteBytes(AVIS_FILE_HANDLE hFile, const void* inBuf, uint32_t bytesToWrite);
AVIS_FIO_API int              AVIS_CALL AvisFio_Flush(AVIS_FILE_HANDLE hFile);
AVIS_FIO_API int              AVIS_CALL AvisFio_Close(AVIS_FILE_HANDLE hFile);

// 2. High-Speed Bulk Whole-File Helpers (avis_fio_bulk.c)
AVIS_FIO_API char*            AVIS_CALL AvisFio_ReadAllUtf8W(const wchar_t* wFilePath, uint32_t* outBytes);
AVIS_FIO_API char*            AVIS_CALL AvisFio_ReadAllUtf8A(const char* utf8FilePath, uint32_t* outBytes);
AVIS_FIO_API void             AVIS_CALL AvisFio_FreeBuffer(void* ptr);
AVIS_FIO_API int              AVIS_CALL AvisFio_ReadAllWideW(const wchar_t* wFilePath, wchar_t* outWideBuf, int maxChars);
AVIS_FIO_API int              AVIS_CALL AvisFio_WriteAllUtf8W(const wchar_t* wFilePath, const char* utf8Data, uint32_t byteLen);
AVIS_FIO_API int              AVIS_CALL AvisFio_WriteAllUtf8A(const char* utf8FilePath, const char* utf8Data, uint32_t byteLen);
AVIS_FIO_API int              AVIS_CALL AvisFio_WriteAllWideW(const wchar_t* wFilePath, const wchar_t* wText);

// 3. Filesystem & Directory Operations (avis_fio_fs.c)
AVIS_FIO_API int              AVIS_CALL AvisFio_FileExistsW(const wchar_t* wFilePath);
AVIS_FIO_API int              AVIS_CALL AvisFio_FileExistsA(const char* utf8FilePath);
AVIS_FIO_API int              AVIS_CALL AvisFio_DirExistsW(const wchar_t* wDirPath);
AVIS_FIO_API int              AVIS_CALL AvisFio_DirExistsA(const char* utf8DirPath);
AVIS_FIO_API int              AVIS_CALL AvisFio_MakeDirW(const wchar_t* wDirPath);
AVIS_FIO_API int              AVIS_CALL AvisFio_MakeDirA(const char* utf8DirPath);
AVIS_FIO_API int              AVIS_CALL AvisFio_DeleteFileW(const wchar_t* wFilePath);
AVIS_FIO_API int              AVIS_CALL AvisFio_DeleteFileA(const char* utf8FilePath);
AVIS_FIO_API int              AVIS_CALL AvisFio_CopyFileW(const wchar_t* wSrcPath, const wchar_t* wDstPath, int overwrite);
AVIS_FIO_API int              AVIS_CALL AvisFio_CopyFileA(const char* utf8SrcPath, const char* utf8DstPath, int overwrite);
AVIS_FIO_API int              AVIS_CALL AvisFio_MoveFileW(const wchar_t* wSrcPath, const wchar_t* wDstPath, int overwrite);
AVIS_FIO_API int              AVIS_CALL AvisFio_MoveFileA(const char* utf8SrcPath, const char* utf8DstPath, int overwrite);

#ifdef __cplusplus
}
#endif

#endif // AVIS_FIO_H
