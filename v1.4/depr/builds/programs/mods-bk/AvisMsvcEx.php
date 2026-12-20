<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Extended MSVC Discovery & CHM Documentation Class Mods
 * Wraps: avis_msvcex.dll & avis_chm.dll (avis_chm.def)
 */
final class AvisMsvcEx
{
    private const DLL = 'avis_msvcex.dll';

    public static function init(): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisMsvcEx_Init');
        return $rc !== false && (int) $rc !== 0;
    }

    public static function findVsInstallDir(): string
    {
        if (AvisCore::load(self::DLL) === 0) {
            return '';
        }
        $buf = AvisCore::alloc(1024);
        if ($buf === 0) {
            return '';
        }
        try {
            $rc = AvisCore::call(self::DLL, 'AvisMsvcEx_GetInstallDirA', $buf, 1024);
            return ($rc !== false && (int) $rc !== 0) ? AvisCore::readUtf8($buf, 1024) : '';
        } finally {
            AvisCore::free($buf);
        }
    }
}

final class AvisChm
{
    private const DLL = 'avis_chm.dll';

    public static function buildReference(string $headerDir, string $workDir, string $outChmPath): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisChm_BuildApiReference', $headerDir, $workDir, $outChmPath) !== 0;
    }

    public static function openHelp(string $chmPath, string $topic = ''): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisChm_OpenHelp', $chmPath, $topic) !== 0;
    }
}
