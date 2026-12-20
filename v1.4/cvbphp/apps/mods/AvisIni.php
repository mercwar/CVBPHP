<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday INI Configuration & Windows Registry Class Mods
 * Wraps: avis_ini.dll & avis_reg.dll
 */
final class AvisIni
{
    private const DLL = 'avis_ini.dll';

    public static function read(string $iniPath, string $section, string $key, string $default = ''): string
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $buf = AvisCore::alloc(4096);
            if ($buf !== 0) {
                try {
                    $rc = AvisCore::call(self::DLL, 'AvisIni_ReadStringA', $iniPath, $section, $key, $default, $buf, 4096);
                    if ($rc !== false) {
                        return AvisCore::readUtf8($buf, 4096);
                    }
                } finally {
                    AvisCore::free($buf);
                }
            }
        }
        if (!is_file($iniPath)) {
            return $default;
        }
        $parsed = @parse_ini_file($iniPath, true);
        return is_array($parsed) && isset($parsed[$section][$key]) ? (string) $parsed[$section][$key] : $default;
    }

    public static function write(string $iniPath, string $section, string $key, string $value): bool
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $rc = AvisCore::call(self::DLL, 'AvisIni_WriteStringA', $iniPath, $section, $key, $value);
            if ($rc !== false) {
                return (int) $rc !== 0;
            }
        }
        return false;
    }
}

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
