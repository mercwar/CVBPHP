<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Extension Package & Authenticode Signing Class Mods
 * Wraps: avis_pkg.dll & avis_sign.dll
 */
final class AvisPkg
{
    private const DLL = 'avis_pkg.dll';

    public static function pack(string $manifestOrDir, string $outPkgPath): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisPkg_PackA', $manifestOrDir, $outPkgPath);
        return $rc !== false && (int) $rc !== 0;
    }

    public static function unpack(string $pkgPath, string $destDir): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisPkg_UnpackA', $pkgPath, $destDir);
        return $rc !== false && (int) $rc !== 0;
    }

    public static function verify(string $pkgPath): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisPkg_VerifyA', $pkgPath);
        return $rc !== false && (int) $rc !== 0;
    }
}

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
