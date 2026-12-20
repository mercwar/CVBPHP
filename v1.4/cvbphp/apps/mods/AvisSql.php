<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday SQL Query & Transaction Class Mod
 * Wraps: avis_sql.dll (avis_sql.def)
 */
final class AvisSql
{
    private const DLL = 'avis_sql.dll';

    public static function init(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_Init') !== 0;
    }

    public static function connect(string $connStr): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_ConnectA', $connStr);
    }

    public static function disconnect(int $hDbc): void
    {
        if ($hDbc !== 0) {
            AvisCore::call(self::DLL, 'AvisSql_Disconnect', $hDbc);
        }
    }

    public static function exec(int $hDbc, string $sql): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_ExecA', $hDbc, $sql);
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function queryAll(int $hDbc, string $sql): array
    {
        $hStmt = (int) AvisCore::call(self::DLL, 'AvisSql_QueryA', $hDbc, $sql);
        if ($hStmt === 0) {
            return [];
        }

        $rows = [];
        try {
            $cols = (int) AvisCore::call(self::DLL, 'AvisSql_ColCount', $hStmt);
            if ($cols <= 0) {
                return [];
            }

            $names = [];
            for ($c = 0; $c < $cols; $c++) {
                $names[$c] = self::readColStr('AvisSql_ColNameA', $hStmt, $c, 256) ?: ('col_' . $c);
            }

            while ((int) AvisCore::call(self::DLL, 'AvisSql_FetchRow', $hStmt) !== 0) {
                $row = [];
                for ($c = 0; $c < $cols; $c++) {
                    $row[$names[$c]] = self::readColStr('AvisSql_GetColA', $hStmt, $c, 16384);
                }
                $rows[] = $row;
            }
        } finally {
            AvisCore::call(self::DLL, 'AvisSql_CloseStmt', $hStmt);
        }

        return $rows;
    }

    public static function beginTx(int $hDbc): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_BeginTx', $hDbc) !== 0;
    }

    public static function commitTx(int $hDbc): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_CommitTx', $hDbc) !== 0;
    }

    public static function rollbackTx(int $hDbc): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisSql_RollbackTx', $hDbc) !== 0;
    }

    private static function readColStr(string $fn, int $hStmt, int $col, int $maxBytes): string
    {
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, $fn, $hStmt, $col, $buf, $maxBytes);
            return $ok !== 0 ? AvisCore::readUtf8($buf, $maxBytes) : '';
        } finally {
            AvisCore::free($buf);
        }
    }
}
