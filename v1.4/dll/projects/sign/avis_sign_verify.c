#ifndef AVIS_SIGN_EXPORTS
#define AVIS_SIGN_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <wincrypt.h>
#include <wintrust.h>
#include <softpub.h>
#include "avis_sign.h"

wchar_t* Sign_ToWide(const char* utf8);
void     Sign_Free(void* p);
int      Sign_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);
int      Sign_FileExistsW(const wchar_t* path);
void     SignCore_Cleanup(void);

AVIS_SIGN_API int AVIS_CALL AvisSign_VerifyFileW(const wchar_t* wTargetFile, wchar_t* outStatusBuf, int maxChars) {
    if (outStatusBuf && maxChars > 0) outStatusBuf[0] = L'\0';
    if (!wTargetFile || !Sign_FileExistsW(wTargetFile)) {
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"FILE_NOT_FOUND", maxChars);
        return 0;
    }

    WINTRUST_FILE_INFO fileInfo;
    ZeroMemory(&fileInfo, sizeof(fileInfo));
    fileInfo.cbStruct      = sizeof(fileInfo);
    fileInfo.pcwszFilePath = wTargetFile;

    GUID actionGuid = WINTRUST_ACTION_GENERIC_VERIFY_V2;
    WINTRUST_DATA wtd;
    ZeroMemory(&wtd, sizeof(wtd));
    wtd.cbStruct            = sizeof(wtd);
    wtd.dwUIChoice          = WTD_UI_NONE;
    wtd.fdwRevocationChecks = WTD_REVOKE_NONE;
    wtd.dwUnionChoice       = WTD_CHOICE_FILE;
    wtd.pFile               = &fileInfo;
    wtd.dwStateAction       = WTD_STATEACTION_VERIFY;

    LONG status = WinVerifyTrust(NULL, &actionGuid, &wtd);
    wtd.dwStateAction = WTD_STATEACTION_CLOSE;
    WinVerifyTrust(NULL, &actionGuid, &wtd);

    if (status == ERROR_SUCCESS) {
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"VALID_TRUSTED", maxChars);
        return 1;
    }
    if (status == CERT_E_UNTRUSTEDROOT || status == CERT_E_CHAINING) {
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"SIGNED_UNTRUSTED_ROOT", maxChars);
        return 2;
    }
    if (outStatusBuf && maxChars > 0) {
        wchar_t msg[128] = {0};
        wsprintfW(msg, L"UNSIGNED_OR_INVALID (0x%08X)", (unsigned int)status);
        lstrcpynW(outStatusBuf, msg, maxChars);
    }
    return 0;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_VerifyFileA(const char* utf8TargetFile, char* outUtf8StatusBuf, int maxBytes) {
    wchar_t* wTgt = Sign_ToWide(utf8TargetFile);
    wchar_t wStat[256] = {0};
    int res = AvisSign_VerifyFileW(wTgt, wStat, 256);
    Sign_Free(wTgt);
    if (outUtf8StatusBuf && maxBytes > 0) Sign_ToUtf8(wStat, outUtf8StatusBuf, maxBytes);
    return res;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_GetSignerInfoW(const wchar_t* wTargetFile, wchar_t* outInfoBuf, int maxChars) {
    if (outInfoBuf && maxChars > 0) outInfoBuf[0] = L'\0';
    if (!wTargetFile || !Sign_FileExistsW(wTargetFile)) return 0;

    HCERTSTORE hStore = NULL;
    HCRYPTMSG  hMsg   = NULL;
    DWORD encoding = 0, contentType = 0, formatType = 0;

    if (!CryptQueryObject(
            CERT_QUERY_OBJECT_FILE,
            wTargetFile,
            CERT_QUERY_CONTENT_FLAG_PKCS7_SIGNED_EMBED,
            CERT_QUERY_FORMAT_FLAG_BINARY,
            0,
            &encoding,
            &contentType,
            &formatType,
            &hStore,
            &hMsg,
            NULL)) {
        return 0;
    }

    DWORD signerInfoSize = 0;
    if (!CryptMsgGetParam(hMsg, CMSG_SIGNER_INFO_PARAM, 0, NULL, &signerInfoSize) || signerInfoSize == 0) {
        if (hMsg) CryptMsgClose(hMsg);
        if (hStore) CertCloseStore(hStore, 0);
        return 0;
    }

    CMSG_SIGNER_INFO* pSignerInfo = (CMSG_SIGNER_INFO*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, signerInfoSize);
    if (!pSignerInfo) {
        if (hMsg) CryptMsgClose(hMsg);
        if (hStore) CertCloseStore(hStore, 0);
        return 0;
    }

    int ok = 0;
    if (CryptMsgGetParam(hMsg, CMSG_SIGNER_INFO_PARAM, 0, pSignerInfo, &signerInfoSize)) {
        CERT_INFO certInfo;
        ZeroMemory(&certInfo, sizeof(certInfo));
        certInfo.Issuer       = pSignerInfo->Issuer;
        certInfo.SerialNumber = pSignerInfo->SerialNumber;

        PCCERT_CONTEXT pCert = CertFindCertificateInStore(
            hStore, X509_ASN_ENCODING | PKCS_7_ASN_ENCODING, 0, CERT_FIND_SUBJECT_CERT, &certInfo, NULL
        );
        if (pCert) {
            wchar_t subj[256]  = {0};
            wchar_t issr[256]  = {0};
            wchar_t thumb[64]  = {0};

            CertGetNameStringW(pCert, CERT_NAME_SIMPLE_DISPLAY_TYPE, 0, NULL, subj, 256);
            CertGetNameStringW(pCert, CERT_NAME_SIMPLE_DISPLAY_TYPE, CERT_NAME_ISSUER_FLAG, NULL, issr, 256);

            BYTE hash[20] = {0};
            DWORD hashLen = sizeof(hash);
            if (CertGetCertificateContextProperty(pCert, CERT_SHA1_HASH_PROP_ID, hash, &hashLen)) {
                for (DWORD i = 0; i < hashLen; i++) {
                    wsprintfW(thumb + (i * 2), L"%02X", hash[i]);
                }
            }

            if (outInfoBuf && maxChars > 0) {
                wchar_t formatted[1024] = {0};
                wsprintfW(formatted, L"SUBJECT=%s\nISSUER=%s\nTHUMBPRINT=%s", subj, issr, thumb);
                lstrcpynW(outInfoBuf, formatted, maxChars);
            }
            CertFreeCertificateContext(pCert);
            ok = 1;
        }
    }

    Sign_Free(pSignerInfo);
    if (hMsg) CryptMsgClose(hMsg);
    if (hStore) CertCloseStore(hStore, 0);
    return ok;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_GetSignerInfoA(const char* utf8TargetFile, char* outUtf8InfoBuf, int maxBytes) {
    wchar_t* wTgt = Sign_ToWide(utf8TargetFile);
    wchar_t wInfo[1024] = {0};
    int ok = AvisSign_GetSignerInfoW(wTgt, wInfo, 1024);
    Sign_Free(wTgt);
    if (ok && outUtf8InfoBuf && maxBytes > 0) {
        return Sign_ToUtf8(wInfo, outUtf8InfoBuf, maxBytes);
    }
    if (outUtf8InfoBuf && maxBytes > 0) outUtf8InfoBuf[0] = '\0';
    return 0;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        SignCore_Cleanup();
    }
    return TRUE;
}