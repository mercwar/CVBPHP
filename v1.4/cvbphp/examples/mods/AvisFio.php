<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday File & Directory Class Mod
 * Wraps: avis_fio.dll (avis_fio.def)
 */
final class AvisFio
{
    private const DLL = 'avis_fio.dll';

    public static function readText(string $path): string
    {
        $sizePtr = AvisCore::alloc(4);
        if ($sizePtr === 0) {
            return '';
        }
        $rawPtr = 0;
        try {
            $rawPtr = (int) AvisCore::call(self::DLL, 'AvisFio_ReadAllUtf8A', $path, $sizePtr);
            if ($rawPtr === 0) {
                return '';
            }
            $len = AvisCore::readI32($sizePtr, 0);
            return $len > 0 ? AvisCore::readUtf8($rawPtr, $len + 1) : '';
        } finally {
            if ($rawPtr !== 0) {
                AvisCore::call(self::DLL, 'AvisFio_FreeBuffer', $rawPtr);
            }
            AvisCore::free($sizePtr);
        }
    }

    public static function writeText(string $path, string $content): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_WriteAllUtf8A', $path, $content, strlen($content)) !== 0;
    }

    public static function exists(string $path): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_FileExistsA', $path) !== 0;
    }

    public static function dirExists(string $dir): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_DirExistsA', $dir) !== 0;
    }

    public static function makeDir(string $dir): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_MakeDirA', $dir) !== 0;
    }

    public static function delete(string $path): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_DeleteFileA', $path) !== 0;
    }

    public static function copy(string $src, string $dst, bool $overwrite = true): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_CopyFileA', $src, $dst, $overwrite ? 0 : 1) !== 0;
    }

    public static function move(string $src, string $dst): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisFio_MoveFileA', $src, $dst) !== 0;
    }
}
