<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Standalone Windows Registry Reader/Writer Class Mod
 * Wraps: avis_reg.dll
 */
final class AvisReg
{
    private const DLL = 'avis_reg.dll';

    public const HKCR = 0x80000000;
    public const HKCU = 0x80000001;
    public const HKLM = 0x80000002;

    public static function readString(int $rootKey, string $subKey, string $valueName, string $default = ''): string
    {
        if (AvisCore::load(self::DLL) === 0) {
            return $default;
        }
        $buf = AvisCore::alloc(4096);
        if ($buf === 0) {
            return $default;
        }
        try {
            $rc = AvisCore::call(self::DLL, 'AvisReg_ReadStringA', $rootKey, $subKey, $valueName, $buf, 4096);
            return ($rc !== false && (int) $rc !== 0) ? AvisCore::readUtf8($buf, 4096) : $default;
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function writeString(int $rootKey, string $subKey, string $valueName, string $value): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisReg_WriteStringA', $rootKey, $subKey, $valueName, $value) !== 0;
    }
}
