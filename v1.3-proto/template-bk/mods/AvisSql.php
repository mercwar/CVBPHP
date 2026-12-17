<?php
class AvisSql {
    private static int $activeDbc = 0;
    private static array $trackedConnections = [];
    private static int $dbcSlotCounter = 100;
    public static function init(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisSql_Init()') !== 0;
    }
    public static function shutdown(AvisFormContext $DLL): void {
        self::$activeDbc = 0;
        self::$trackedConnections = [];
        $DLL->exec('AvisSql_Shutdown()');
    }
    public static function connect(AvisFormContext $DLL, string $connectionString): int {
        $escapedConn = addslashes($connectionString);
        $hDbc = (int)$DLL->exec("AvisSql_ConnectW(\"$escapedConn\")");
        if ($hDbc !== 0) {
            self::$activeDbc = $hDbc;
            $slotId = self::$dbcSlotCounter++;
            $trackerHandle = AvisTracker::letEx($DLL, AvisTracker::NS_KERN, $slotId, 64);
            self::$trackedConnections['DBC:' . $hDbc] = [
            'slotId' => $slotId,
            'trackerHandle' => $trackerHandle,
            'hDbc' => $hDbc,
            'connStr' => $connectionString,
            ];
        }
        return $hDbc;
    }
    public static function disconnect(AvisFormContext $DLL, ?int $hDbc = null): void {
        $handle = $hDbc ?? self::$activeDbc;
        if ($handle === 0) {
            return;
        }
        if (isset(self::$trackedConnections['DBC:' . $handle])) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$trackedConnections['DBC:' . $handle]['slotId']);
            unset(self::$trackedConnections['DBC:' . $handle]);
        }
        if ($handle === self::$activeDbc) {
            self::$activeDbc = 0;
        }
        $DLL->exec("AvisSql_Disconnect($handle)");
    }
    public static function exec(
    AvisFormContext $DLL,
    string $sql,
    int $maxErrChars = 1024,
    ?int $hDbc = null
    ): bool {
        $handle = $hDbc ?? self::$activeDbc;
        $escapedSql = addslashes($sql);
        $result = (int)$DLL->exec("AvisSql_ExecW($handle, \"$escapedSql\", $maxErrChars)");
        if ($result === 0 && class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY SQL Error', __FILE__, __LINE__, "SQL failed: {$sql
        }
        ");
    }
    return $result !== 0;
}

public static function queryJson(
AvisFormContext $DLL,
string $sql,
int $maxJsonBytes = 65536,
?int $hDbc = null
): array {
    $handle = $hDbc ?? self::$activeDbc;
    $escapedSql = addslashes($sql);
    $rawJson = (string)$DLL->exec("AvisSql_QueryJsonUtf8W($handle, \"$escapedSql\", $maxJsonBytes)");
    if ($rawJson === '') {
        return [];
    }
    $decoded = json_decode($rawJson, true);
    return is_array($decoded) ? $decoded : [];
}

public static function exportTemplate(
AvisFormContext $DLL,
string $sql,
string $outFilePath,
string $rowTemplateUtf8,
?int $hDbc = null
): bool {
    $handle = $hDbc ?? self::$activeDbc;
    $escapedSql = addslashes($sql);
    $escapedPath = addslashes($outFilePath);
    $escapedTpl = addslashes($rowTemplateUtf8);
    return (int)$DLL->exec(
    "AvisSql_ExportTemplateW($handle, \"$escapedSql\", \"$escapedPath\", \"$escapedTpl\")"
    ) !== 0;
}

public static function getActiveDbc(): int {
    return self::$activeDbc;
}

public static function getTrackedConnections(): array {
    return self::$trackedConnections;
}

}
