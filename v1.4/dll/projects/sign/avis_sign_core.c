#ifndef AVIS_SIGN_EXPORTS
#define AVIS_SIGN_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <wincrypt.h>
#include "avis_sign.h"

#define SIGNER_SUBJECT_FILE          0x01
#define SIGNER_CERT_STORE            0x02
#define SIGNER_CERT_POLICY_CHAIN     0x02
#define SIGNER_NO_ATTR               0x00
#define SIGNER_TIMESTAMP_RFC3161     0x02

#ifndef CALG_SHA_256
#define CALG_SHA_256                 0x0000800C
#endif

typedef struct _SIGNER_FILE_INFO {
    DWORD   cbSize;
    LPCWSTR pwszFileName;
    HANDLE  hFile;
} SIGNER_FILE_INFO;

typedef struct _SIGNER_SUBJECT_INFO {
    DWORD cbSize;
    DWORD *pdwIndex;
    DWORD dwSubjectChoice;
    union {
        SIGNER_FILE_INFO *pSignerFileInfo;
        void             *pSignerBlobInfo;
    };
} SIGNER_SUBJECT_INFO;

typedef struct _SIGNER_CERT_STORE_INFO {
    DWORD          cbSize;
    PCCERT_CONTEXT pSigningCert;
    DWORD          dwFlags;
    HCERTSTORE     hCertStore;
} SIGNER_CERT_STORE_INFO;

typedef struct _SIGNER_CERT {
    DWORD cbSize;
    DWORD dwCertChoice;
    union {
        LPCWSTR                pwszSpcFile;
        SIGNER_CERT_STORE_INFO *pCertStoreInfo;
        void                   *pSpcChainInfo;
    };
    HWND hwnd;
} SIGNER_CERT;

typedef struct _SIGNER_SIGNATURE_INFO {
    DWORD   cbSize;
    ALG_ID  algidHash;
    DWORD   dwAttrChoice;
    union {
        void *pAttrAuthcode;
    };
    PCRYPT_ATTRIBUTES psAuthenticated;
    PCRYPT_ATTRIBUTES psUnauthenticated;
} SIGNER_SIGNATURE_INFO;

typedef HRESULT (WINAPI *PFN_SignerSignEx2)(
    DWORD                  dwFlags,
    SIGNER_SUBJECT_INFO    *pSubjectInfo,
    SIGNER_CERT            *pSignerCert,
    SIGNER_SIGNATURE_INFO  *pSignatureInfo,
    void                   *pProviderInfo,
    DWORD                  dwTimestampFlags,
    PCSTR                  pszTimestampAlgorithmOid,
    PCWSTR                 pwszHttpTimeStamp,
    PCRYPT_ATTRIBUTES      psRequest,
    void                   *pSipData,
    void                   **ppSignerContext,
    PCERT_STRONG_SIGN_PARA pCryptoPolicy,
    void                   *pReserved
);

typedef void (WINAPI *PFN_SignerFreeSignerContext)(void *pSignerContext);

static HMODULE                     g_hMssign          = NULL;
static PFN_SignerSignEx2           pfnSignerSignEx2   = NULL;
static PFN_SignerFreeSignerContext pfnSignerFreeCtx   = NULL;
static volatile uint32_t           g_lastSignHr       = 0;

wchar_t* Sign_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Sign_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

int Sign_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';
    if (!wStr || !wStr[0]) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wStr, -1, outBuf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

int Sign_FileExistsW(const wchar_t* path) {
    if (!path || !path[0]) return 0;
    DWORD attr = GetFileAttributesW(path);
    return (attr != INVALID_FILE_ATTRIBUTES && !(attr & FILE_ATTRIBUTE_DIRECTORY)) ? 1 : 0;
}

static int EnsureMssignLoaded(void) {
    if (pfnSignerSignEx2) return 1;
    if (!g_hMssign) g_hMssign = LoadLibraryW(L"mssign32.dll");
    if (!g_hMssign) return 0;
    pfnSignerSignEx2 = (PFN_SignerSignEx2)GetProcAddress(g_hMssign, "SignerSignEx2");
    pfnSignerFreeCtx = (PFN_SignerFreeSignerContext)GetProcAddress(g_hMssign, "SignerFreeSignerContext");
    return (pfnSignerSignEx2 != NULL) ? 1 : 0;
}

static int SignWithCertContext(const wchar_t* wTargetFile, PCCERT_CONTEXT pCert, HCERTSTORE hStore, const wchar_t* wTimestampUrl, wchar_t* outStatusBuf, int maxChars) {
    if (!EnsureMssignLoaded()) {
        g_lastSignHr = (uint32_t)E_NOINTERFACE;
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=MSSIGN32_UNAVAILABLE", maxChars);
        return 0;
    }

    DWORD subIndex = 0;
    SIGNER_FILE_INFO fileInfo;
    ZeroMemory(&fileInfo, sizeof(fileInfo));
    fileInfo.cbSize       = sizeof(fileInfo);
    fileInfo.pwszFileName = wTargetFile;

    SIGNER_SUBJECT_INFO subInfo;
    ZeroMemory(&subInfo, sizeof(subInfo));
    subInfo.cbSize          = sizeof(subInfo);
    subInfo.pdwIndex        = &subIndex;
    subInfo.dwSubjectChoice = SIGNER_SUBJECT_FILE;
    subInfo.pSignerFileInfo = &fileInfo;

    SIGNER_CERT_STORE_INFO storeInfo;
    ZeroMemory(&storeInfo, sizeof(storeInfo));
    storeInfo.cbSize       = sizeof(storeInfo);
    storeInfo.pSigningCert = pCert;
    storeInfo.dwFlags      = SIGNER_CERT_POLICY_CHAIN;
    storeInfo.hCertStore   = hStore;

    SIGNER_CERT signerCert;
    ZeroMemory(&signerCert, sizeof(signerCert));
    signerCert.cbSize         = sizeof(signerCert);
    signerCert.dwCertChoice   = SIGNER_CERT_STORE;
    signerCert.pCertStoreInfo = &storeInfo;

    SIGNER_SIGNATURE_INFO sigInfo;
    ZeroMemory(&sigInfo, sizeof(sigInfo));
    sigInfo.cbSize       = sizeof(sigInfo);
    sigInfo.algidHash    = CALG_SHA_256;
    sigInfo.dwAttrChoice = SIGNER_NO_ATTR;

    int hasTs = (wTimestampUrl && wTimestampUrl[0]) ? 1 : 0;
    void* pSignerCtx = NULL;

    HRESULT hr = pfnSignerSignEx2(
        0,
        &subInfo,
        &signerCert,
        &sigInfo,
        NULL,
        hasTs ? SIGNER_TIMESTAMP_RFC3161 : 0,
        hasTs ? szOID_NIST_sha256 : NULL,
        hasTs ? wTimestampUrl : NULL,
        NULL,
        NULL,
        &pSignerCtx,
        NULL,
        NULL
    );

    if (pSignerCtx && pfnSignerFreeCtx) pfnSignerFreeCtx(pSignerCtx);

    g_lastSignHr = (uint32_t)hr;
    if (SUCCEEDED(hr)) {
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"OK=SIGNED_SHA256", maxChars);
        return 1;
    }

    if (outStatusBuf && maxChars > 0) {
        wchar_t msg[128] = {0};
        wsprintfW(msg, L"ERROR=SIGNER_FAILED (0x%08X)", (unsigned int)hr);
        lstrcpynW(outStatusBuf, msg, maxChars);
    }
    return 0;
}

static PCCERT_CONTEXT FindSigningCertInStore(HCERTSTORE hStore) {
    PCCERT_CONTEXT pCert = NULL;
    while ((pCert = CertEnumCertificatesInStore(hStore, pCert)) != NULL) {
        DWORD keySpec = 0;
        BOOL callerFree = FALSE;
        HCRYPTPROV_OR_NCRYPT_KEY_HANDLE hKey = 0;
        if (CryptAcquireCertificatePrivateKey(pCert, CRYPT_ACQUIRE_SILENT_FLAG | CRYPT_ACQUIRE_ALLOW_NCRYPT_KEY_FLAG, NULL, &hKey, &keySpec, &callerFree)) {
            if (callerFree && hKey) {
                if (keySpec == CERT_NCRYPT_KEY_SPEC) NCryptFreeObject(hKey);
                else CryptReleaseContext(hKey, 0);
            }
            return pCert;
        }
    }
    return NULL;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_IsReady(void) {
    return EnsureMssignLoaded();
}

AVIS_SIGN_API uint32_t AVIS_CALL AvisSign_GetLastError(void) {
    return g_lastSignHr;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_SignWithPfxW(const wchar_t* wTargetFile, const wchar_t* wPfxPath, const wchar_t* wPassword, const wchar_t* wTimestampUrl, wchar_t* outStatusBuf, int maxChars) {
    if (outStatusBuf && maxChars > 0) outStatusBuf[0] = L'\0';
    if (!wTargetFile || !Sign_FileExistsW(wTargetFile) || !wPfxPath || !Sign_FileExistsW(wPfxPath)) {
        g_lastSignHr = (uint32_t)ERROR_FILE_NOT_FOUND;
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=TARGET_OR_PFX_NOT_FOUND", maxChars);
        return 0;
    }

    HANDLE hFile = CreateFileW(wPfxPath, GENERIC_READ, FILE_SHARE_READ, NULL, OPEN_EXISTING, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hFile == INVALID_HANDLE_VALUE) return 0;

    DWORD pfxSize = GetFileSize(hFile, NULL);
    if (pfxSize == 0 || pfxSize == INVALID_FILE_SIZE) {
        CloseHandle(hFile);
        return 0;
    }

    BYTE* pfxBytes = (BYTE*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, pfxSize);
    if (!pfxBytes) {
        CloseHandle(hFile);
        return 0;
    }

    DWORD bytesRead = 0;
    ReadFile(hFile, pfxBytes, pfxSize, &bytesRead, NULL);
    CloseHandle(hFile);

    CRYPT_DATA_BLOB pfxBlob;
    pfxBlob.cbData = bytesRead;
    pfxBlob.pbData = pfxBytes;

    HCERTSTORE hStore = PFXImportCertStore(&pfxBlob, wPassword ? wPassword : L"", CRYPT_EXPORTABLE | PKCS12_NO_PERSIST_KEY);
    Sign_Free(pfxBytes);

    if (!hStore) {
        g_lastSignHr = GetLastError();
        if (outStatusBuf && maxChars > 0) {
            wchar_t msg[128] = {0};
            wsprintfW(msg, L"ERROR=PFX_IMPORT_FAILED (0x%08X)", (unsigned int)g_lastSignHr);
            lstrcpynW(outStatusBuf, msg, maxChars);
        }
        return 0;
    }

    PCCERT_CONTEXT pCert = FindSigningCertInStore(hStore);
    if (!pCert) {
        CertCloseStore(hStore, CERT_CLOSE_STORE_FORCE_FLAG);
        g_lastSignHr = (uint32_t)CRYPT_E_NOT_FOUND;
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=NO_PRIVATE_KEY_CERT_IN_PFX", maxChars);
        return 0;
    }

    int ok = SignWithCertContext(wTargetFile, pCert, hStore, wTimestampUrl, outStatusBuf, maxChars);
    CertFreeCertificateContext(pCert);
    CertCloseStore(hStore, CERT_CLOSE_STORE_FORCE_FLAG);
    return ok;
}

AVIS_SIGN_API int AVIS_CALL AvisSign_SignWithPfxA(const char* utf8TargetFile, const char* utf8PfxPath, const char* utf8Password, const char* utf8TimestampUrl, char* outUtf8StatusBuf, int maxBytes) {
    wchar_t* wTgt = Sign_ToWide(utf8TargetFile);
    wchar_t* wPfx = Sign_ToWide(utf8PfxPath);
    wchar_t* wPwd = Sign_ToWide(utf8Password);
    wchar_t* wTs  = Sign_ToWide(utf8TimestampUrl);
    wchar_t wStat[256] = {0};

    int ok = AvisSign_SignWithPfxW(wTgt, wPfx, wPwd, wTs, wStat, 256);
    if (outUtf8StatusBuf && maxBytes > 0) Sign_ToUtf8(wStat, outUtf8StatusBuf, maxBytes);

    Sign_Free(wTs);
    Sign_Free(wPwd);
Sign_Free(wPfx);
Sign_Free(wTgt);
return ok;
}
static int HexToBytes20(const wchar_t* hex, BYTE* outHash) {
if (!hex || !outHash) return 0;
int idx = 0;
for (int i = 0; hex[i] && idx < 20; i++) {
wchar_t c = hex[i];
if (c == L' ' || c == L':') continue;
int hi = (c >= L'0' && c <= L'9') ? (c - L'0') :
(c >= L'a' && c <= L'f') ? (c - L'a' + 10) :
(c >= L'A' && c <= L'F') ? (c - L'A' + 10) : -1;
wchar_t c2 = hex[++i];
int lo = (c2 >= L'0' && c2 <= L'9') ? (c2 - L'0') :
(c2 >= L'a' && c2 <= L'f') ? (c2 - L'a' + 10) :
(c2 >= L'A' && c2 <= L'F') ? (c2 - L'A' + 10) : -1;
if (hi < 0 || lo < 0) return 0;
outHash[idx++] = (BYTE)((hi << 4) | lo);
}
return (idx == 20) ? 1 : 0;
}
AVIS_SIGN_API int AVIS_CALL AvisSign_SignWithThumbprintW(const wchar_t* wTargetFile, const wchar_t* wHexThumbprint, int useMachineStore, const wchar_t* wTimestampUrl, wchar_t* outStatusBuf, int maxChars) {
if (outStatusBuf && maxChars > 0) outStatusBuf[0] = L'\0';
BYTE hashBytes[20] = {0};
if (!wTargetFile || !Sign_FileExistsW(wTargetFile) || !HexToBytes20(wHexThumbprint, hashBytes)) {
if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=INVALID_FILE_OR_THUMBPRINT", maxChars);
return 0;
}
DWORD storeLoc = useMachineStore ? CERT_SYSTEM_STORE_LOCAL_MACHINE : CERT_SYSTEM_STORE_CURRENT_USER;
HCERTSTORE hStore = CertOpenStore(CERT_STORE_PROV_SYSTEM_W, 0, 0, storeLoc | CERT_STORE_READONLY_FLAG, L"MY");
if (!hStore) return 0;
CRYPT_HASH_BLOB blob = { 20, hashBytes };
PCCERT_CONTEXT pCert = CertFindCertificateInStore(hStore, X509_ASN_ENCODING | PKCS_7_ASN_ENCODING, 0, CERT_FIND_SHA1_HASH, &blob, NULL);
if (!pCert) {
CertCloseStore(hStore, 0);
if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=CERT_THUMBPRINT_NOT_FOUND", maxChars);
return 0;
}
int ok = SignWithCertContext(wTargetFile, pCert, hStore, wTimestampUrl, outStatusBuf, maxChars);
CertFreeCertificateContext(pCert);
CertCloseStore(hStore, 0);
return ok;
}
AVIS_SIGN_API int AVIS_CALL AvisSign_SignWithThumbprintA(const char* utf8TargetFile, const char* utf8HexThumbprint, int useMachineStore, const char* utf8TimestampUrl, char* outUtf8StatusBuf, int maxBytes) {
wchar_t* wTgt = Sign_ToWide(utf8TargetFile);
wchar_t* wThm = Sign_ToWide(utf8HexThumbprint);
wchar_t* wTs  = Sign_ToWide(utf8TimestampUrl);
wchar_t wStat[256] = {0};
int ok = AvisSign_SignWithThumbprintW(wTgt, wThm, useMachineStore, wTs, wStat, 256);
if (outUtf8StatusBuf && maxBytes > 0) Sign_ToUtf8(wStat, outUtf8StatusBuf, maxBytes);
Sign_Free(wTs);
Sign_Free(wThm);
Sign_Free(wTgt);
return ok;
}
AVIS_SIGN_API int AVIS_CALL AvisSign_CreateSelfSignedPfxW(const wchar_t* wSubject, const wchar_t* wOutPfxPath, const wchar_t* wPassword, wchar_t* outStatusBuf, int maxChars) {
    if (outStatusBuf && maxChars > 0) outStatusBuf[0] = L'\0';
    if (!wOutPfxPath || !wOutPfxPath[0]) return 0;

    const wchar_t* subj = (wSubject && wSubject[0]) ? wSubject : L"CN=CVBPHP Code Signing";
    const wchar_t* pass = (wPassword && wPassword[0]) ? wPassword : L"cvbphp";

    BYTE subjEncoded[512] = {0};
    DWORD subjLen = sizeof(subjEncoded);
    if (!CertStrToNameW(X509_ASN_ENCODING, subj, CERT_X500_NAME_STR, NULL, subjEncoded, &subjLen, NULL)) {
        g_lastSignHr = GetLastError();
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=INVALID_SUBJECT_DN", maxChars);
        return 0;
    }

    CERT_NAME_BLOB subjectBlob = { subjLen, subjEncoded };

    wchar_t containerName[64] = {0};
    wsprintfW(containerName, L"AvisSignTmp_%u_%u", GetCurrentProcessId(), GetTickCount());

    HCRYPTPROV hProv = 0;
    if (!CryptAcquireContextW(&hProv, containerName, MS_ENH_RSA_AES_PROV_W, PROV_RSA_AES, CRYPT_NEWKEYSET)) {
        g_lastSignHr = GetLastError();
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=KEY_CONTAINER_FAILED", maxChars);
        return 0;
    }

    HCRYPTKEY hKey = 0;
    if (!CryptGenKey(hProv, AT_SIGNATURE, (2048 << 16) | CRYPT_EXPORTABLE, &hKey)) {
        g_lastSignHr = GetLastError();
        CryptReleaseContext(hProv, 0);
        CryptAcquireContextW(&hProv, containerName, MS_ENH_RSA_AES_PROV_W, PROV_RSA_AES, CRYPT_DELETEKEYSET);
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=RSA_KEYGEN_FAILED", maxChars);
        return 0;
    }
    CryptDestroyKey(hKey);

    CRYPT_KEY_PROV_INFO kpi;
    ZeroMemory(&kpi, sizeof(kpi));
    kpi.pwszContainerName = containerName;
    kpi.pwszProvName      = (LPWSTR)MS_ENH_RSA_AES_PROV_W;
    kpi.dwProvType        = PROV_RSA_AES;
    kpi.dwKeySpec         = AT_SIGNATURE;

    CRYPT_ALGORITHM_IDENTIFIER sigAlg;
    ZeroMemory(&sigAlg, sizeof(sigAlg));
    sigAlg.pszObjId = (LPSTR)szOID_RSA_SHA256RSA;

    // Add Code Signing EKU (1.3.6.1.5.5.7.3.3)
    LPSTR ekuOid = (LPSTR)szOID_PKIX_KP_CODE_SIGNING;
    CERT_ENHKEY_USAGE ekuUsage = { 1, &ekuOid };
    BYTE ekuEncoded[128] = {0};
    DWORD ekuLen = sizeof(ekuEncoded);
    CryptEncodeObject(X509_ASN_ENCODING, szOID_ENHANCED_KEY_USAGE, &ekuUsage, ekuEncoded, &ekuLen);

    CERT_EXTENSION ext;
    ZeroMemory(&ext, sizeof(ext));
    ext.pszObjId  = (LPSTR)szOID_ENHANCED_KEY_USAGE;
    ext.fCritical = FALSE;
    ext.Value.cbData = ekuLen;
    ext.Value.pbData = ekuEncoded;
    CERT_EXTENSIONS exts = { 1, &ext };

    SYSTEMTIME stStart, stEnd;
    GetSystemTime(&stStart);
    stEnd = stStart;
    stEnd.wYear += 5;

    PCCERT_CONTEXT pCert = CertCreateSelfSignCertificate(
        hProv, &subjectBlob, 0, &kpi, &sigAlg, &stStart, &stEnd, &exts
    );
    if (!pCert) {
        g_lastSignHr = GetLastError();
        CryptReleaseContext(hProv, 0);
        CryptAcquireContextW(&hProv, containerName, MS_ENH_RSA_AES_PROV_W, PROV_RSA_AES, CRYPT_DELETEKEYSET);
        if (outStatusBuf && maxChars > 0) lstrcpynW(outStatusBuf, L"ERROR=SELF_SIGN_CERT_FAILED", maxChars);
        return 0;
    }

    HCERTSTORE hMemStore = CertOpenStore(CERT_STORE_PROV_MEMORY, 0, 0, 0, NULL);
    CertAddCertificateContextToStore(hMemStore, pCert, CERT_STORE_ADD_ALWAYS, NULL);

    CRYPT_DATA_BLOB pfxBlob = { 0, NULL };
    int ok = 0;
    if (PFXExportCertStoreEx(hMemStore, &pfxBlob, pass, NULL, EXPORT_PRIVATE_KEYS) && pfxBlob.cbData > 0) {
        pfxBlob.pbData = (BYTE*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, pfxBlob.cbData);
        if (pfxBlob.pbData && PFXExportCertStoreEx(hMemStore, &pfxBlob, pass, NULL, EXPORT_PRIVATE_KEYS)) {
            HANDLE hOut = CreateFileW(wOutPfxPath, GENERIC_WRITE, 0, NULL, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
            if (hOut != INVALID_HANDLE_VALUE) {
                DWORD written = 0;
                WriteFile(hOut, pfxBlob.pbData, pfxBlob.cbData, &written, NULL);
                CloseHandle(hOut);
                ok = (written == pfxBlob.cbData) ? 1 : 0;
            }
        }
        Sign_Free(pfxBlob.pbData);
    }

    CertCloseStore(hMemStore, 0);
    CertFreeCertificateContext(pCert);
    CryptReleaseContext(hProv, 0);
    CryptAcquireContextW(&hProv, containerName, MS_ENH_RSA_AES_PROV_W, PROV_RSA_AES, CRYPT_DELETEKEYSET);

    if (outStatusBuf && maxChars > 0) {
        lstrcpynW(outStatusBuf, ok ? L"OK=PFX_CREATED" : L"ERROR=PFX_EXPORT_FAILED", maxChars);
    }
    return ok;
}


AVIS_SIGN_API int AVIS_CALL AvisSign_CreateSelfSignedPfxA(const char* utf8Subject, const char* utf8OutPfxPath, const char* utf8Password, char* outUtf8StatusBuf, int maxBytes) {
wchar_t* wSub = Sign_ToWide(utf8Subject);
wchar_t* wPfx = Sign_ToWide(utf8OutPfxPath);
wchar_t* wPwd = Sign_ToWide(utf8Password);
wchar_t wStat[256] = {0};
int ok = AvisSign_CreateSelfSignedPfxW(wSub, wPfx, wPwd, wStat, 256);
if (outUtf8StatusBuf && maxBytes > 0) Sign_ToUtf8(wStat, outUtf8StatusBuf, maxBytes);
Sign_Free(wPwd);
Sign_Free(wPfx);
Sign_Free(wSub);
return ok;
}
void SignCore_Cleanup(void) {
if (g_hMssign) {
FreeLibrary(g_hMssign);
g_hMssign = NULL;
pfnSignerSignEx2 = NULL;
pfnSignerFreeCtx = NULL;
}
}