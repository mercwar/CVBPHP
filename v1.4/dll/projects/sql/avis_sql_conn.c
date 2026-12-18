#ifndef AVIS_SQL_EXPORTS
#define AVIS_SQL_EXPORTS
#endif
#include "avis_sql.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <sql.h>
#include <sqlext.h>

static SQLHENV g_hEnv = SQL_NULL_HENV;

wchar_t* Sql_ToWide(const char* utf8) {
    if (!utf8) return NULL;
    int len = MultiByteToWideChar(CP_UTF8, 0, utf8, -1, NULL, 0);
    if (len <= 0) return NULL;
    wchar_t* w = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)len * sizeof(wchar_t));
    if (w) MultiByteToWideChar(CP_UTF8, 0, utf8, -1, w, len);
    return w;
}

void Sql_Free(void* p) {
    if (p) HeapFree(GetProcessHeap(), 0, p);
}

void Sql_ExtractDiagW(SQLSMALLINT handleType, SQLHANDLE handle, wchar_t* outErr, int maxChars) {
    if (!outErr || maxChars <= 0) return;
    outErr[0] = L'\0';
    SQLWCHAR state[8] = {0}, msg[512] = {0};
    SQLINTEGER nativeErr = 0;
    SQLSMALLINT msgLen = 0;
    if (SQL_SUCCEEDED(SQLGetDiagRecW(handleType, handle, 1, state, &nativeErr, msg, 511, &msgLen))) {
        lstrcpynW(outErr, L"[", maxChars);
        if (maxChars > 2) lstrcpynW(outErr + 1, state, maxChars - 1);
        int cur = lstrlenW(outErr);
        if (cur + 3 < maxChars) {
            lstrcpyW(outErr + cur, L"] ");
            cur += 2;
        }
        if (cur < maxChars - 1) {
            lstrcpynW(outErr + cur, msg, maxChars - cur);
        }
    }
}


AVIS_SQL_API int AVIS_CALL AvisSql_Init(void) {
    if (g_hEnv != SQL_NULL_HENV) return 1;
    if (!SQL_SUCCEEDED(SQLAllocHandle(SQL_HANDLE_ENV, SQL_NULL_HANDLE, &g_hEnv))) {
        g_hEnv = SQL_NULL_HENV;
        return 0;
    }
    if (!SQL_SUCCEEDED(SQLSetEnvAttr(g_hEnv, SQL_ATTR_ODBC_VERSION, (SQLPOINTER)SQL_OV_ODBC3, 0))) {
        SQLFreeHandle(SQL_HANDLE_ENV, g_hEnv);
        g_hEnv = SQL_NULL_HENV;
        return 0;
    }
    return 1;
}

AVIS_SQL_API void AVIS_CALL AvisSql_Shutdown(void) {
    if (g_hEnv != SQL_NULL_HENV) {
        SQLFreeHandle(SQL_HANDLE_ENV, g_hEnv);
        g_hEnv = SQL_NULL_HENV;
    }
}

AVIS_SQL_API uint64_t AVIS_CALL AvisSql_ConnectW(const wchar_t* wConnStr) {
    if (!wConnStr || !wConnStr[0]) return 0;
    if (g_hEnv == SQL_NULL_HENV && !AvisSql_Init()) return 0;

    SQLHDBC hDbc = SQL_NULL_HDBC;
    if (!SQL_SUCCEEDED(SQLAllocHandle(SQL_HANDLE_DBC, g_hEnv, &hDbc))) return 0;

    SQLWCHAR outConn[1024] = {0};
    SQLSMALLINT outLen = 0;
    SQLRETURN rc = SQLDriverConnectW(hDbc, NULL, (SQLWCHAR*)wConnStr, SQL_NTS, outConn, 1024, &outLen, SQL_DRIVER_NOPROMPT);
    if (!SQL_SUCCEEDED(rc)) {
        SQLFreeHandle(SQL_HANDLE_DBC, hDbc);
        return 0;
    }
    return (uint64_t)(uintptr_t)hDbc;
}

AVIS_SQL_API uint64_t AVIS_CALL AvisSql_ConnectA(const char* utf8ConnStr) {
    wchar_t* wConn = Sql_ToWide(utf8ConnStr);
    uint64_t h = AvisSql_ConnectW(wConn);
    Sql_Free(wConn);
    return h;
}

AVIS_SQL_API void AVIS_CALL AvisSql_Disconnect(uint64_t hDbc) {
    if (!hDbc) return;
    SQLHDBC dbc = (SQLHDBC)(uintptr_t)hDbc;
    SQLDisconnect(dbc);
    SQLFreeHandle(SQL_HANDLE_DBC, dbc);
}

AVIS_SQL_API int AVIS_CALL AvisSql_ExecW(uint64_t hDbc, const wchar_t* wSql, wchar_t* outErr, int maxErrChars) {
    if (outErr && maxErrChars > 0) outErr[0] = L'\0';
    if (!hDbc || !wSql || !wSql[0]) return -1;

    SQLHSTMT hStmt = SQL_NULL_HSTMT;
    if (!SQL_SUCCEEDED(SQLAllocHandle(SQL_HANDLE_STMT, (SQLHDBC)(uintptr_t)hDbc, &hStmt))) return -1;

    SQLRETURN rc = SQLExecDirectW(hStmt, (SQLWCHAR*)wSql, SQL_NTS);
    if (!SQL_SUCCEEDED(rc) && rc != SQL_NO_DATA) {
        Sql_ExtractDiagW(SQL_HANDLE_STMT, hStmt, outErr, maxErrChars);
        SQLFreeHandle(SQL_HANDLE_STMT, hStmt);
        return -1;
    }

    SQLLEN affected = 0;
    SQLRowCount(hStmt, &affected);
    SQLFreeHandle(SQL_HANDLE_STMT, hStmt);
    return (affected >= 0) ? (int)affected : 0;
}

AVIS_SQL_API int AVIS_CALL AvisSql_ExecA(uint64_t hDbc, const char* utf8Sql, char* outErrUtf8, int maxErrBytes) {
    if (outErrUtf8 && maxErrBytes > 0) outErrUtf8[0] = '\0';
    wchar_t* wSql = Sql_ToWide(utf8Sql);
    wchar_t wErr[512] = {0};
    int res = AvisSql_ExecW(hDbc, wSql, wErr, 512);
    Sql_Free(wSql);
    if (res < 0 && outErrUtf8 && maxErrBytes > 0 && wErr[0]) {
        WideCharToMultiByte(CP_UTF8, 0, wErr, -1, outErrUtf8, maxErrBytes, NULL, NULL);
    }
    return res;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        AvisSql_Shutdown();
    }
    return TRUE;
}
