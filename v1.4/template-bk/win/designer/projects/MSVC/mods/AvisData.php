<?php
class AvisData {
    /**
    * Reads a nested key/path across .json, .ini, .xml, or .csv without format-specific boilerplate.
    * Examples:
    * JSON: "window.title" or "controls.0.name"
    * INI: "Compiler.Flags" (Section.Key)
    * XML: "Project.OutputDir" or "Target@Platform" (Tag@Attribute)
    * CSV: "0.ProjectName" (RowIndex.ColumnName)
    */
    public static function readNested(
    AvisFormContext $DLL,
    string $filePath,
    string $keyPath,
    string $default = ''
    ): string {
        $resolved = self::resolvePath($DLL, $filePath);
        $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
        if ($ext === 'ini') {
            $parts = explode('.', $keyPath, 2);
            $section = $parts[0] ?? 'General';
            $key = $parts[1] ?? $keyPath;
            return AvisCsvIni::iniReadStr($DLL, $resolved, $section, $key, $default);
        }
        if ($ext === 'csv') {
            $parts = explode('.', $keyPath, 2);
            $rowIndex = (int)($parts[0] ?? 0);
            $colKey = $parts[1] ?? '0';
            $hCsv = AvisCsvIni::csvOpen($DLL, $resolved, true);
            if ($hCsv === 0) {
                return $default;
            }
            $val = ctype_digit($colKey)
            ? AvisCsvIni::csvGetCell($DLL, $hCsv, $rowIndex, (int)$colKey)
            : AvisCsvIni::csvGetCellByName($DLL, $hCsv, $rowIndex, $colKey);
            AvisCsvIni::csvClose($DLL, $hCsv);
            return $val !== '' ? $val : $default;
        }
        if ($ext === 'xml') {
            if (str_contains($keyPath, '@')) {
                [$tag, $attr] = explode('@', $keyPath, 2);
                $val = AvisJsonXml::xmlReadTagAttr($DLL, $resolved, $tag, $attr);
                return $val !== '' ? $val : $default;
            }
            $segments = explode('.', $keyPath);
            $leafTag = end($segments);
            $val = AvisJsonXml::xmlReadTagText($DLL, $resolved, $leafTag);
            return $val !== '' ? $val : $default;
        }
        $hRoot = AvisJsonXml::jsonParseFile($DLL, $resolved);
        if ($hRoot === 0) {
            return $default;
        }
        $segments = explode('.', $keyPath);
        $leafKey = array_pop($segments);
        $cursor = $hRoot;
        foreach ($segments as $segment) {
            $cursor = ctype_digit($segment)
            ? AvisJsonXml::jsonGetArrayItem($DLL, $cursor, (int)$segment)
            : AvisJsonXml::jsonGetObjectItem($DLL, $cursor, $segment);
            if ($cursor === 0) {
                AvisJsonXml::jsonFree($DLL, $hRoot);
                return $default;
            }
        }
        $val = AvisJsonXml::jsonGetString($DLL, $cursor, $leafKey);
        AvisJsonXml::jsonFree($DLL, $hRoot);
        return $val !== '' ? $val : $default;
    }
    /**
    * Writes a nested key/path into .json, .ini, or .csv using one uniform signature.
    */
    public static function writeNested(
    AvisFormContext $DLL,
    string $filePath,
    string $keyPath,
    string $value
    ): bool {
        $resolved = self::resolvePath($DLL, $filePath);
        $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
        if ($ext === 'ini') {
            $parts = explode('.', $keyPath, 2);
            $section = $parts[0] ?? 'General';
            $key = $parts[1] ?? $keyPath;
            return AvisCsvIni::iniWriteStr($DLL, $resolved, $section, $key, $value);
        }
        if ($ext === 'csv') {
            $parts = explode('.', $keyPath, 2);
            $rowIndex = (int)($parts[0] ?? 0);
            $colKey = $parts[1] ?? '0';
            $hCsv = AvisCsvIni::csvOpen($DLL, $resolved, true);
            if ($hCsv === 0) {
                return false;
            }
            $colIndex = ctype_digit($colKey)
            ? (int)$colKey
            : AvisCsvIni::csvFindColByName($DLL, $hCsv, $colKey);
            $ok = ($colIndex >= 0) && AvisCsvIni::csvSetCell($DLL, $hCsv, $rowIndex, $colIndex, $value);
            if ($ok) {
                AvisCsvIni::csvSave($DLL, $hCsv, $resolved);
            }
            AvisCsvIni::csvClose($DLL, $hCsv);
            return $ok;
        }
        $hRoot = AvisJsonXml::jsonParseFile($DLL, $resolved);
        if ($hRoot === 0) {
            $hRoot = AvisJsonXml::jsonParseString($DLL, '{}');
        }
        $segments = explode('.', $keyPath);
        $leafKey = array_pop($segments);
        $cursor = $hRoot;
        foreach ($segments as $segment) {
            $cursor = ctype_digit($segment)
            ? AvisJsonXml::jsonGetArrayItem($DLL, $cursor, (int)$segment)
            : AvisJsonXml::jsonGetObjectItem($DLL, $cursor, $segment);
            if ($cursor === 0) {
                AvisJsonXml::jsonFree($DLL, $hRoot);
                return false;
            }
        }
        $ok = AvisJsonXml::jsonSetString($DLL, $cursor, $leafKey, $value);
        if ($ok) {
            AvisJsonXml::jsonSaveFile($DLL, $hRoot, $resolved, true);
        }
        AvisJsonXml::jsonFree($DLL, $hRoot);
        return $ok;
    }
    /**
    * Imports any resource file (.json, .ini, .xml, .csv) directly into AvisSession SQL storage.
    */
    public static function importFileToSessionDb(
    AvisFormContext $DLL,
    string $projectName,
    string $filePath
    ): bool {
        $resolved = self::resolvePath($DLL, $filePath);
        $unitName = basename($resolved);
        $unitType = strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) ?: 'txt';
        $content = AvisFio::readAllUtf8($DLL, $resolved);
        return AvisSession::saveProjectUnit($DLL, $projectName, $unitName, $content, $unitType);
    }
    public static function resolvePath(AvisFormContext $DLL, string $filePath): string {
        if (class_exists('AvisFio')) {
            return AvisFio::resolvePath($DLL, $filePath);
        }
        return $filePath;
    }
}
