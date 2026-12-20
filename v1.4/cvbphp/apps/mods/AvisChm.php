<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Standalone CHM API Reference Builder & Help Viewer Class Mod
 * Wraps: avis_chm.dll (avis_chm.def)
 */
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
