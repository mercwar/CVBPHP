#ifndef AVIS_SIGN_H
#define AVIS_SIGN_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_SIGN_EXPORTS)
  #define AVIS_SIGN_API __declspec(dllexport)
#else
  #define AVIS_SIGN_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. Native Authenticode Signing & PFX Certificate Creation (avis_sign_core.c)
AVIS_SIGN_API int      AVIS_CALL AvisSign_IsReady(void);
AVIS_SIGN_API uint32_t AVIS_CALL AvisSign_GetLastError(void);

AVIS_SIGN_API int      AVIS_CALL AvisSign_SignWithPfxW(const wchar_t* wTargetFile, const wchar_t* wPfxPath, const wchar_t* wPassword, const wchar_t* wTimestampUrl, wchar_t* outStatusBuf, int maxChars);
AVIS_SIGN_API int      AVIS_CALL AvisSign_SignWithPfxA(const char* utf8TargetFile, const char* utf8PfxPath, const char* utf8Password, const char* utf8TimestampUrl, char* outUtf8StatusBuf, int maxBytes);

AVIS_SIGN_API int      AVIS_CALL AvisSign_SignWithThumbprintW(const wchar_t* wTargetFile, const wchar_t* wHexThumbprint, int useMachineStore, const wchar_t* wTimestampUrl, wchar_t* outStatusBuf, int maxChars);
AVIS_SIGN_API int      AVIS_CALL AvisSign_SignWithThumbprintA(const char* utf8TargetFile, const char* utf8HexThumbprint, int useMachineStore, const char* utf8TimestampUrl, char* outUtf8StatusBuf, int maxBytes);

AVIS_SIGN_API int      AVIS_CALL AvisSign_CreateSelfSignedPfxW(const wchar_t* wSubject, const wchar_t* wOutPfxPath, const wchar_t* wPassword, wchar_t* outStatusBuf, int maxChars);
AVIS_SIGN_API int      AVIS_CALL AvisSign_CreateSelfSignedPfxA(const char* utf8Subject, const char* utf8OutPfxPath, const char* utf8Password, char* outUtf8StatusBuf, int maxBytes);

// 2. Native WinVerifyTrust & Signer Certificate Inspection (avis_sign_verify.c)
AVIS_SIGN_API int      AVIS_CALL AvisSign_VerifyFileW(const wchar_t* wTargetFile, wchar_t* outStatusBuf, int maxChars);
AVIS_SIGN_API int      AVIS_CALL AvisSign_VerifyFileA(const char* utf8TargetFile, char* outUtf8StatusBuf, int maxBytes);

AVIS_SIGN_API int      AVIS_CALL AvisSign_GetSignerInfoW(const wchar_t* wTargetFile, wchar_t* outInfoBuf, int maxChars);
AVIS_SIGN_API int      AVIS_CALL AvisSign_GetSignerInfoA(const char* utf8TargetFile, char* outUtf8InfoBuf, int maxBytes);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_SIGN_H */
