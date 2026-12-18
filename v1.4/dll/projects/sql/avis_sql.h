#ifndef AVIS_SQL_H
#define AVIS_SQL_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_SQL_EXPORTS)
  #define AVIS_SQL_API __declspec(dllexport)
#else
  #define AVIS_SQL_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. ODBC Environment & Connection Lifecycle (avis_sql_conn.c)
AVIS_SQL_API int      AVIS_CALL AvisSql_Init(void);
AVIS_SQL_API void     AVIS_CALL AvisSql_Shutdown(void);

AVIS_SQL_API uint64_t AVIS_CALL AvisSql_ConnectW(const wchar_t* wConnStr);
AVIS_SQL_API uint64_t AVIS_CALL AvisSql_ConnectA(const char* utf8ConnStr);
AVIS_SQL_API void     AVIS_CALL AvisSql_Disconnect(uint64_t hDbc);

AVIS_SQL_API int      AVIS_CALL AvisSql_ExecW(uint64_t hDbc, const wchar_t* wSql, wchar_t* outErr, int maxErrChars);
AVIS_SQL_API int      AVIS_CALL AvisSql_ExecA(uint64_t hDbc, const char* utf8Sql, char* outErrUtf8, int maxErrBytes);

// 2. Raw ODBC Cursor, Column Fetch & Transactions (avis_sql_db.c)
AVIS_SQL_API uint64_t AVIS_CALL AvisSql_QueryW(uint64_t hDbc, const wchar_t* wSql, wchar_t* outErr, int maxErrChars);
AVIS_SQL_API uint64_t AVIS_CALL AvisSql_QueryA(uint64_t hDbc, const char* utf8Sql, char* outErrUtf8, int maxErrBytes);
AVIS_SQL_API int      AVIS_CALL AvisSql_FetchRow(uint64_t hStmt);
AVIS_SQL_API int      AVIS_CALL AvisSql_ColCount(uint64_t hStmt);
AVIS_SQL_API int      AVIS_CALL AvisSql_ColNameW(uint64_t hStmt, int colIndex, wchar_t* outBuf, int maxChars);
AVIS_SQL_API int      AVIS_CALL AvisSql_ColNameA(uint64_t hStmt, int colIndex, char* outUtf8Buf, int maxBytes);
AVIS_SQL_API int      AVIS_CALL AvisSql_GetColW(uint64_t hStmt, int colIndex, wchar_t* outBuf, int maxChars, int* outIsNull);
AVIS_SQL_API int      AVIS_CALL AvisSql_GetColA(uint64_t hStmt, int colIndex, char* outUtf8Buf, int maxBytes, int* outIsNull);
AVIS_SQL_API void     AVIS_CALL AvisSql_CloseStmt(uint64_t hStmt);

AVIS_SQL_API int      AVIS_CALL AvisSql_BeginTx(uint64_t hDbc);
AVIS_SQL_API int      AVIS_CALL AvisSql_CommitTx(uint64_t hDbc);
AVIS_SQL_API int      AVIS_CALL AvisSql_RollbackTx(uint64_t hDbc);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_SQL_H */
