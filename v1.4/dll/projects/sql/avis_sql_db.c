#ifndef AVIS_SQL_EXPORTS
#define AVIS_SQL_EXPORTS
#endif
#include "avis_sql.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <sql.h>
#include <sqlext.h>

wchar_t* Sql_ToWide(const char* utf8);
void     Sql_Free(void* p);
void     Sql_ExtractDiagW(SQLSMALLINT handleType, SQLHANDLE handle, wchar_t* outErr, int maxChars);

AVIS_SQL_API uint64_t AVIS_CALL AvisSql_QueryW(uint64_t hDbc, const wchar_t* wSql, wchar_t* outErr, int maxErrChars) {
    if (outErr && maxErrChars > 0) outErr[0] = L'\0';
    if (!hDbc || !wSql || !wSql[0]) return 0;

    SQLHSTMT hStmt = SQL_NULL_HSTMT;
    if (!SQL_SUCCEEDED(SQLAllocHandle(SQL_HANDLE_STMT, (SQLHDBC)(uintptr_t)hDbc, &hStmt))) return 0;

    SQLRETURN rc = SQLExecDirectW(hStmt, (SQLWCHAR*)wSql, SQL_NTS);
    if (!SQL_SUCCEEDED(rc) && rc != SQL_NO_DATA) {
        Sql_ExtractDiagW(SQL_HANDLE_STMT, hStmt, outErr, maxErrChars);
        SQLFreeHandle(SQL_HANDLE_STMT, hStmt);
        return 0;
    }
    return (uint64_t)(uintptr_t)hStmt;
}

AVIS_SQL_API uint64_t AVIS_CALL AvisSql_QueryA(uint64_t hDbc, const char* utf8Sql, char* outErrUtf8, int maxErrBytes) {
    if (outErrUtf8 && maxErrBytes > 0) outErrUtf8[0] = '\0';
    wchar_t* wSql = Sql_ToWide(utf8Sql);
    wchar_t wErr[512] = {0};
    uint64_t hStmt = AvisSql_QueryW(hDbc, wSql, wErr, 512);
    Sql_Free(wSql);
    if (!hStmt && outErrUtf8 && maxErrBytes > 0 && wErr[0]) {
        WideCharToMultiByte(CP_UTF8, 0, wErr, -1, outErrUtf8, maxErrBytes, NULL, NULL);
    }
    return hStmt;
}

AVIS_SQL_API int AVIS_CALL AvisSql_FetchRow(uint64_t hStmt) {
    if (!hStmt) return 0;
    SQLRETURN rc = SQLFetch((SQLHSTMT)(uintptr_t)hStmt);
    return SQL_SUCCEEDED(rc) ? 1 : 0;
}

AVIS_SQL_API int AVIS_CALL AvisSql_ColCount(uint64_t hStmt) {
    if (!hStmt) return 0;
    SQLSMALLINT cols = 0;
    if (!SQL_SUCCEEDED(SQLNumResultCols((SQLHSTMT)(uintptr_t)hStmt, &cols))) return 0;
    return (int)cols;
}

AVIS_SQL_API int AVIS_CALL AvisSql_ColNameW(uint64_t hStmt, int colIndex, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!hStmt || colIndex < 0) return 0;

    SQLSMALLINT nameLen = 0, dataType = 0, decDigits = 0, nullable = 0;
    SQLULEN colSize = 0;
    SQLRETURN rc = SQLDescribeColW((SQLHSTMT)(uintptr_t)hStmt, (SQLUSMALLINT)(colIndex + 1),
        (SQLWCHAR*)outBuf, (SQLSMALLINT)(maxChars - 1), &nameLen, &dataType, &colSize, &decDigits, &nullable);
    if (!SQL_SUCCEEDED(rc)) {
        outBuf[0] = L'\0';
        return 0;
    }
    outBuf[maxChars - 1] = L'\0';
    return lstrlenW(outBuf);
}

AVIS_SQL_API int AVIS_CALL AvisSql_ColNameA(uint64_t hStmt, int colIndex, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    wchar_t wName[256] = {0};
    if (AvisSql_ColNameW(hStmt, colIndex, wName, 256) <= 0) return 0;
    int written = WideCharToMultiByte(CP_UTF8, 0, wName, -1, outUtf8Buf, maxBytes, NULL, NULL);
    return (written > 0) ? (written - 1) : 0;
}

AVIS_SQL_API int AVIS_CALL AvisSql_GetColW(uint64_t hStmt, int colIndex, wchar_t* outBuf, int maxChars, int* outIsNull) {
    if (outIsNull) *outIsNull = 1;
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!hStmt || colIndex < 0) return 0;

    SQLLEN ind = 0;
    SQLRETURN rc = SQLGetData((SQLHSTMT)(uintptr_t)hStmt, (SQLUSMALLINT)(colIndex + 1),
        SQL_C_WCHAR, outBuf, (SQLLEN)((maxChars - 1) * sizeof(wchar_t)), &ind);
    if (!SQL_SUCCEEDED(rc) || ind == SQL_NULL_DATA) {
        outBuf[0] = L'\0';
        if (outIsNull) *outIsNull = 1;
        return 0;
    }
    if (outIsNull) *outIsNull = 0;
    outBuf[maxChars - 1] = L'\0';
    return lstrlenW(outBuf);
}

AVIS_SQL_API int AVIS_CALL AvisSql_GetColA(uint64_t hStmt, int colIndex, char* outUtf8Buf, int maxBytes, int* outIsNull) {
    if (outIsNull) *outIsNull = 1;
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';

    wchar_t* wTmp = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)maxBytes * sizeof(wchar_t));
    if (!wTmp) return 0;

    int isNull = 1, len = 0;
    int wLen = AvisSql_GetColW(hStmt, colIndex, wTmp, maxBytes, &isNull);
    if (outIsNull) *outIsNull = isNull;
    if (!isNull && wLen > 0) {
        int written = WideCharToMultiByte(CP_UTF8, 0, wTmp, -1, outUtf8Buf, maxBytes, NULL, NULL);
        if (written > 0) len = written - 1;
    }
    Sql_Free(wTmp);
    return len;
}

AVIS_SQL_API void AVIS_CALL AvisSql_CloseStmt(uint64_t hStmt) {
    if (!hStmt) return;
    SQLFreeHandle(SQL_HANDLE_STMT, (SQLHSTMT)(uintptr_t)hStmt);
}

AVIS_SQL_API int AVIS_CALL AvisSql_BeginTx(uint64_t hDbc) {
    if (!hDbc) return 0;
    SQLRETURN rc = SQLSetConnectAttrW((SQLHDBC)(uintptr_t)hDbc, SQL_ATTR_AUTOCOMMIT, (SQLPOINTER)SQL_AUTOCOMMIT_OFF, SQL_IS_UINTEGER);
    return SQL_SUCCEEDED(rc) ? 1 : 0;
}

AVIS_SQL_API int AVIS_CALL AvisSql_CommitTx(uint64_t hDbc) {
    if (!hDbc) return 0;
    SQLHDBC dbc = (SQLHDBC)(uintptr_t)hDbc;
    SQLRETURN rc = SQLEndTran(SQL_HANDLE_DBC, dbc, SQL_COMMIT);
    SQLSetConnectAttrW(dbc, SQL_ATTR_AUTOCOMMIT, (SQLPOINTER)SQL_AUTOCOMMIT_ON, SQL_IS_UINTEGER);
    return SQL_SUCCEEDED(rc) ? 1 : 0;
}

AVIS_SQL_API int AVIS_CALL AvisSql_RollbackTx(uint64_t hDbc) {
    if (!hDbc) return 0;
    SQLHDBC dbc = (SQLHDBC)(uintptr_t)hDbc;
    SQLRETURN rc = SQLEndTran(SQL_HANDLE_DBC, dbc, SQL_ROLLBACK);
    SQLSetConnectAttrW(dbc, SQL_ATTR_AUTOCOMMIT, (SQLPOINTER)SQL_AUTOCOMMIT_ON, SQL_IS_UINTEGER);
    return SQL_SUCCEEDED(rc) ? 1 : 0;
}
