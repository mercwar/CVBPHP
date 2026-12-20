<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisRoot.php';

/**
 * CVBPHP v1.4 — Main Host Gateway & Boot Logger Class Mod
 * Wraps: avis.dll (avis.h)
 */
final class AvisMain
{
    private const DLL = 'avis.dll';

    public static function getHostVersion(): string
    {
        $ptr = (int) AvisCore::call(self::DLL, 'Avis_GetHostVersion');
        return $ptr !== 0 ? AvisCore::readUtf8($ptr, 256) : '1.4';
    }

    public static function getExtDir(): string
    {
        $wPtr = (int) AvisCore::call(self::DLL, 'Avis_GetExtDir');
        return $wPtr !== 0 ? AvisRoot::wideToUtf8($wPtr, 1024) : '';
    }

    public static function getRedistDllDir(): string
    {
        $wPtr = (int) AvisCore::call(self::DLL, 'Avis_GetRedistDllDir');
        return $wPtr !== 0 ? AvisRoot::wideToUtf8($wPtr, 1024) : '';
    }

    public static function writeBootLog(string $message): void
    {
        $wText = AvisRoot::utf8ToWide($message);
        if ($wText === 0) {
            return;
        }
        try {
            AvisCore::call(self::DLL, 'Avis_WriteBootLogW', $wText);
        } finally {
            AvisCore::free($wText);
        }
    }
}
