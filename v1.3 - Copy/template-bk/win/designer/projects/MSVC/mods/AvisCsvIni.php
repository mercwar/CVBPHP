<?php
class AvisCsvIni {
    private static array $trackedHandles = [];
    private static int $slotCounter = 400;
    // =========================================================================
    // CSV API (avis_csv.dll — 12 Exports)
    // =========================================================================
    public static function csvOpen(AvisFormContext $DLL, string $filePath, bool $hasHeader = true): int {
        $escaped = addslashes(AvisData::resolvePath($DLL, $filePath));
        $hdr = $hasHeader ? 1 : 0;
        $hCsv = (int)$DLL->exec("AvisCsv_OpenFileW(\"$escaped\", $hdr)");
        self::trackHandle($DLL, 'CSV', $hCsv, $filePath);
        return $hCsv;
    }
    public static function csvCreate(AvisFormContext $DLL, bool $hasHeader = true): int {
        $hdr = $hasHeader ? 1 : 0;
        $hCsv = (int)$DLL->exec("AvisCsv_Create($hdr)");
        self::trackHandle($DLL, 'CSV', $hCsv, 'memory');
        return $hCsv;
    }
    public static function csvSave(AvisFormContext $DLL, int $hCsv, string $outFilePath): bool {
        $escaped = addslashes(AvisData::resolvePath($DLL, $outFilePath));
        return (int)$DLL->exec("AvisCsv_SaveFileW($hCsv, \"$escaped\")") !== 0;
    }
    public static function csvClose(AvisFormContext $DLL, int $hCsv): void {
        self::untrackHandle($DLL, 'CSV', $hCsv);
        $DLL->exec("AvisCsv_Close($hCsv)");
    }
    public static function csvGetRowCount(AvisFormContext $DLL, int $hCsv): int {
        return (int)$DLL->exec("AvisCsv_GetRowCount($hCsv)");
    }
    public static function csvGetColCount(AvisFormContext $DLL, int $hCsv, int $rowIndex = 0): int {
        return (int)$DLL->exec("AvisCsv_GetColCount($hCsv, $rowIndex)");
    }
    public static function csvFindColByName(AvisFormContext $DLL, int $hCsv, string $colName): int {
        $escaped = addslashes($colName);
        return (int)$DLL->exec("AvisCsv_FindColByNameW($hCsv, \"$escaped\")");
    }
    public static function csvGetCell(
    AvisFormContext $DLL,
    int $hCsv,
    int $rowIndex,
    int $colIndex,
    int $maxChars = 4096
    ): string {
        return (string)$DLL->exec("AvisCsv_GetCellW($hCsv, $rowIndex, $colIndex, $maxChars)");
    }
    public static function csvGetCellByName(
    AvisFormContext $DLL,
    int $hCsv,
    int $rowIndex,
    string $colName,
    int $maxChars = 4096
    ): string {
        $escaped = addslashes($colName);
        return (string)$DLL->exec("AvisCsv_GetCellByNameW($hCsv, $rowIndex, \"$escaped\", $maxChars)");
    }
    public static function csvSetCell(
    AvisFormContext $DLL,
    int $hCsv,
    int $rowIndex,
    int $colIndex,
    string $value
    ): bool {
        $escaped = addslashes($value);
        return (int)$DLL->exec("AvisCsv_SetCellW($hCsv, $rowIndex, $colIndex, \"$escaped\")") !== 0;
    }
    public static function csvAddRow(AvisFormContext $DLL, int $hCsv, array|string $fields): bool {
        $pipeJoined = is_array($fields) ? implode('|', $fields) : $fields;
        $escaped = addslashes($pipeJoined);
        return (int)$DLL->exec("AvisCsv_AddRowW($hCsv, \"$escaped\")") !== 0;
    }
    public static function csvAppendRowToFile(
    AvisFormContext $DLL,
    string $filePath,
    array|string $fields
    ): bool {
        $escapedPath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $pipeJoined = is_array($fields) ? implode('|', $fields) : $fields;
        $escapedData = addslashes($pipeJoined);
        return (int)$DLL->exec("AvisCsv_AppendRowToFileW(\"$escapedPath\", \"$escapedData\")") !== 0;
    }
    // =========================================================================
    // INI API (avis_ini.dll — 8 Exports)
    // =========================================================================
    public static function iniReadStr(
    AvisFormContext $DLL,
    string $filePath,
    string $section,
    string $key,
    string $default = '',
    int $maxChars = 4096
    ): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        $eKey = addslashes($key);
        $eDef = addslashes($default);
        return (string)$DLL->exec("AvisIni_ReadStrW(\"$ePath\", \"$eSec\", \"$eKey\", \"$eDef\", $maxChars)");
    }
    public static function iniReadInt(
    AvisFormContext $DLL,
    string $filePath,
    string $section,
    string $key,
    int $defaultVal = 0
    ): int {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisIni_ReadIntW(\"$ePath\", \"$eSec\", \"$eKey\", $defaultVal)");
    }
    public static function iniWriteStr(
    AvisFormContext $DLL,
    string $filePath,
    string $section,
    string $key,
    string $value
    ): bool {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        $eKey = addslashes($key);
        $eVal = addslashes($value);
        return (int)$DLL->exec("AvisIni_WriteStrW(\"$ePath\", \"$eSec\", \"$eKey\", \"$eVal\")") !== 0;
    }
    public static function iniWriteInt(
    AvisFormContext $DLL,
    string $filePath,
    string $section,
    string $key,
    int $value
    ): bool {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisIni_WriteIntW(\"$ePath\", \"$eSec\", \"$eKey\", $value)") !== 0;
    }
    public static function iniDeleteKey(AvisFormContext $DLL, string $filePath, string $section, string $key): bool {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisIni_DeleteKeyW(\"$ePath\", \"$eSec\", \"$eKey\")") !== 0;
    }
    public static function iniDeleteSection(AvisFormContext $DLL, string $filePath, string $section): bool {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        return (int)$DLL->exec("AvisIni_DeleteSectionW(\"$ePath\", \"$eSec\")") !== 0;
    }
    public static function iniListSections(AvisFormContext $DLL, string $filePath, int $maxChars = 8192): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        return (string)$DLL->exec("AvisIni_ListSectionsW(\"$ePath\", $maxChars)");
    }
    public static function iniListSectionKeys(
    AvisFormContext $DLL,
    string $filePath,
    string $section,
    int $maxChars = 8192
    ): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eSec = addslashes($section);
        return (string)$DLL->exec("AvisIni_ListSectionKeysW(\"$ePath\", \"$eSec\", $maxChars)");
    }
    private static function trackHandle(AvisFormContext $DLL, string $kind, int $handle, string $label): void {
        if ($handle === 0 || !class_exists('AvisTracker')) {
            return;
        }
        $slotId = self::$slotCounter++;
        AvisTracker::letEx($DLL, AvisTracker::NS_MODS, $slotId, 64);
        self::$trackedHandles[$kind . ':' . $handle] = [
        'slotId' => $slotId,
        'kind' => $kind,
        'handle' => $handle,
        'label' => $label,
        ];
    }
    private static function untrackHandle(AvisFormContext $DLL, string $kind, int $handle): void {
        $key = $kind . ':' . $handle;
        if (isset(self::$trackedHandles[$key]) && class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_MODS, self::$trackedHandles[$key]['slotId']);
            unset(self::$trackedHandles[$key]);
        }
    }
}
