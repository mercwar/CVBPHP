<?php
class AvisJsonXml {
    private static array $trackedHandles = [];
    private static int $slotCounter = 300;
    // =========================================================================
    // JSON API (avis_json.dll — 13 Exports)
    // =========================================================================
    public static function jsonIsReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisJson_IsReady()') !== 0;
    }
    public static function jsonParseFile(AvisFormContext $DLL, string $filePath): int {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $hJson = (int)$DLL->exec("AvisJson_ParseFileW(\"$ePath\")");
        self::trackHandle($DLL, 'JSON', $hJson, $filePath);
        return $hJson;
    }
    public static function jsonParseString(AvisFormContext $DLL, string $jsonText): int {
        $eJson = addslashes($jsonText);
        $hJson = (int)$DLL->exec("AvisJson_ParseStringW(\"$eJson\")");
        self::trackHandle($DLL, 'JSON', $hJson, 'memory');
        return $hJson;
    }
    public static function jsonSaveFile(
    AvisFormContext $DLL,
    int $hJson,
    string $filePath,
    bool $formatted = true
    ): bool {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $fmt = $formatted ? 1 : 0;
        return (int)$DLL->exec("AvisJson_SaveFileW($hJson, \"$ePath\", $fmt)") !== 0;
    }
    public static function jsonFree(AvisFormContext $DLL, int $hJson): void {
        self::untrackHandle($DLL, 'JSON', $hJson);
        $DLL->exec("AvisJson_Free($hJson)");
    }
    public static function jsonGetString(
    AvisFormContext $DLL,
    int $hJson,
    string $key,
    int $maxChars = 8192
    ): string {
        $eKey = addslashes($key);
        return (string)$DLL->exec("AvisJson_GetStringW($hJson, \"$eKey\", $maxChars)");
    }
    public static function jsonSetString(AvisFormContext $DLL, int $hJson, string $key, string $value): bool {
        $eKey = addslashes($key);
        $eVal = addslashes($value);
        return (int)$DLL->exec("AvisJson_SetStringW($hJson, \"$eKey\", \"$eVal\")") !== 0;
    }
    public static function jsonGetInt(AvisFormContext $DLL, int $hJson, string $key, int $defaultVal = 0): int {
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisJson_GetIntW($hJson, \"$eKey\", $defaultVal)");
    }
    public static function jsonSetInt(AvisFormContext $DLL, int $hJson, string $key, int $val): bool {
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisJson_SetIntW($hJson, \"$eKey\", $val)") !== 0;
    }
    public static function jsonArrayCount(AvisFormContext $DLL, int $hArray): int {
        return (int)$DLL->exec("AvisJson_ArrayCount($hArray)");
    }
    public static function jsonGetArrayItem(AvisFormContext $DLL, int $hArray, int $index): int {
        return (int)$DLL->exec("AvisJson_GetArrayItem($hArray, $index)");
    }
    public static function jsonGetObjectItem(AvisFormContext $DLL, int $hObj, string $key): int {
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisJson_GetObjectItemW($hObj, \"$eKey\")");
    }
    public static function jsonPushKeyToHwnd(AvisFormContext $DLL, int $hJson, string $key, int $targetHwnd): bool {
        $eKey = addslashes($key);
        return (int)$DLL->exec("AvisJson_PushKeyToHwndW($hJson, \"$eKey\", $targetHwnd)") !== 0;
    }
    // =========================================================================
    // XML API (avis_xml.dll — 11 Exports)
    // =========================================================================
    public static function xmlReadTagText(
    AvisFormContext $DLL,
    string $filePath,
    string $tagName,
    int $maxChars = 8192
    ): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eTag = addslashes($tagName);
        return (string)$DLL->exec("AvisXml_ReadTagTextW(\"$ePath\", \"$eTag\", $maxChars)");
    }
    public static function xmlReadTagAttr(
    AvisFormContext $DLL,
    string $filePath,
    string $tagName,
    string $attrName,
    int $maxChars = 4096
    ): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        $eTag = addslashes($tagName);
        $eAttr = addslashes($attrName);
        return (string)$DLL->exec("AvisXml_ReadTagAttrW(\"$ePath\", \"$eTag\", \"$eAttr\", $maxChars)");
    }
    public static function xmlReadMemTagText(
    AvisFormContext $DLL,
    string $xmlContent,
    string $tagName,
    int $maxChars = 8192
    ): string {
        $eXml = addslashes($xmlContent);
        $eTag = addslashes($tagName);
        return (string)$DLL->exec("AvisXml_ReadMemTagTextW(\"$eXml\", \"$eTag\", $maxChars)");
    }
    public static function xmlListElements(AvisFormContext $DLL, string $filePath, int $maxChars = 16384): string {
        $ePath = addslashes(AvisData::resolvePath($DLL, $filePath));
        return (string)$DLL->exec("AvisXml_ListElementsW(\"$ePath\", $maxChars)");
    }
    public static function xmlCreateFile(AvisFormContext $DLL, string $outFilePath, string $rootElement): int {
        $ePath = addslashes(AvisData::resolvePath($DLL, $outFilePath));
        $eRoot = addslashes($rootElement);
        $hWriter = (int)$DLL->exec("AvisXml_CreateFileW(\"$ePath\", \"$eRoot\")");
        self::trackHandle($DLL, 'XML', $hWriter, $outFilePath);
        return $hWriter;
    }
    public static function xmlBeginElement(AvisFormContext $DLL, int $hWriter, string $tagName): bool {
        $eTag = addslashes($tagName);
        return (int)$DLL->exec("AvisXml_BeginElementW($hWriter, \"$eTag\")") !== 0;
    }
    public static function xmlWriteAttr(AvisFormContext $DLL, int $hWriter, string $attrName, string $value): bool {
        $eAttr = addslashes($attrName);
        $eVal = addslashes($value);
        return (int)$DLL->exec("AvisXml_WriteAttrW($hWriter, \"$eAttr\", \"$eVal\")") !== 0;
    }
    public static function xmlWriteText(AvisFormContext $DLL, int $hWriter, string $text): bool {
        $eText = addslashes($text);
        return (int)$DLL->exec("AvisXml_WriteTextW($hWriter, \"$eText\")") !== 0;
    }
    public static function xmlWriteTagValue(
    AvisFormContext $DLL,
    int $hWriter,
    string $tagName,
    string $text
    ): bool {
        $eTag = addslashes($tagName);
        $eText = addslashes($text);
        return (int)$DLL->exec("AvisXml_WriteTagValueW($hWriter, \"$eTag\", \"$eText\")") !== 0;
    }
    public static function xmlEndElement(AvisFormContext $DLL, int $hWriter): bool {
        return (int)$DLL->exec("AvisXml_EndElement($hWriter)") !== 0;
    }
    public static function xmlCloseFile(AvisFormContext $DLL, int $hWriter): bool {
        self::untrackHandle($DLL, 'XML', $hWriter);
        return (int)$DLL->exec("AvisXml_CloseFile($hWriter)") !== 0;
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
