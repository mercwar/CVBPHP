<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Native JSON Class Mod
 * Wraps: avis_json.dll (cJSON)
 */
final class AvisJson
{
    private const DLL = 'avis_json.dll';

    public static function validate(string $json): bool
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $rc = AvisCore::call(self::DLL, 'AvisJson_Validate', $json);
            if ($rc !== false) {
                return (int) $rc !== 0;
            }
        }
        json_decode($json);
        return json_last_error() === JSON_ERROR_NONE;
    }

    public static function getString(string $json, string $keyPath, string $default = ''): string
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $buf = AvisCore::alloc(4096);
            if ($buf !== 0) {
                try {
                    $rc = AvisCore::call(self::DLL, 'AvisJson_GetStringA', $json, $keyPath, $buf, 4096);
                    if ($rc !== false && (int) $rc !== 0) {
                        return AvisCore::readUtf8($buf, 4096);
                    }
                } finally {
                    AvisCore::free($buf);
                }
            }
        }
        $data = json_decode($json, true);
        return is_array($data) && isset($data[$keyPath]) ? (string) $data[$keyPath] : $default;
    }
}
