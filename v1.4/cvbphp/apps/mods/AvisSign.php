<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Standalone File Hashing & Authenticode Verification Class Mod
 * Wraps: avis_sign.dll
 */
final class AvisSign
{
    private const DLL = 'avis_sign.dll';

    public static function sha256File(string $filePath): string
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $buf = AvisCore::alloc(128);
            if ($buf !== 0) {
                try {
                    $rc = AvisCore::call(self::DLL, 'AvisSign_HashFileA', $filePath, $buf, 128);
                    if ($rc !== false && (int) $rc !== 0) {
                        return AvisCore::readUtf8($buf, 128);
                    }
                } finally {
                    AvisCore::free($buf);
                }
            }
        }
        return is_file($filePath) ? (hash_file('sha256', $filePath) ?: '') : '';
    }

    public static function verifySignature(string $binaryPath): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisSign_VerifyFileA', $binaryPath);
        return $rc !== false && (int) $rc !== 0;
    }
}
