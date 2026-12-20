<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Root Directory, Path & Folder Listing Class Mod
 * Wraps: avis_root.dll (avis_root.def)
 */
final class AvisRoot
{
    private const DLL      = 'avis_root.dll';
    private const MAX_PATH = 1024;
    private const LIST_CAP = 65536;

    public static function getRootDir(): string
    {
        $wBuf = AvisCore::alloc(self::MAX_PATH * 2);
        if ($wBuf === 0) {
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisRoot_GetRootDirW', $wBuf, self::MAX_PATH);
            return $ok !== 0 ? self::wideToUtf8($wBuf, self::MAX_PATH) : '';
        } finally {
            AvisCore::free($wBuf);
        }
    }

    public static function getWorkDir(): string
    {
        $wBuf = AvisCore::alloc(self::MAX_PATH * 2);
        if ($wBuf === 0) {
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisRoot_GetWorkDirW', $wBuf, self::MAX_PATH);
            return $ok !== 0 ? self::wideToUtf8($wBuf, self::MAX_PATH) : '';
        } finally {
            AvisCore::free($wBuf);
        }
    }

    public static function setWorkDir(string $dir): bool
    {
        $wDir = self::utf8ToWide($dir);
        if ($wDir === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL, 'AvisRoot_SetWorkDirW', $wDir) !== 0;
        } finally {
            AvisCore::free($wDir);
        }
    }

    public static function makePath(string $baseDir, string $subPath): string
    {
        $wBase = self::utf8ToWide($baseDir);
        $wSub  = self::utf8ToWide($subPath);
        $wOut  = AvisCore::alloc(self::MAX_PATH * 2);
        if ($wBase === 0 || $wSub === 0 || $wOut === 0) {
            AvisCore::free($wBase);
            AvisCore::free($wSub);
            AvisCore::free($wOut);
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisRoot_MakePathW', $wBase, $wSub, $wOut, self::MAX_PATH);
            return $ok !== 0 ? self::wideToUtf8($wOut, self::MAX_PATH) : '';
        } finally {
            AvisCore::free($wBase);
            AvisCore::free($wSub);
            AvisCore::free($wOut);
        }
    }

    public static function ensureDir(string $dir): bool
    {
        $wDir = self::utf8ToWide($dir);
        if ($wDir === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL, 'AvisRoot_EnsureDirW', $wDir) !== 0;
        } finally {
            AvisCore::free($wDir);
        }
    }

    public static function dirExists(string $dir): bool
    {
        $wDir = self::utf8ToWide($dir);
        if ($wDir === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL, 'AvisRoot_DirExistsW', $wDir) !== 0;
        } finally {
            AvisCore::free($wDir);
        }
    }

    /**
     * @return string[]
     */
    public static function listFolder(string $dir, string $pattern = '*'): array
    {
        $wDir = self::utf8ToWide($dir);
        $wPat = self::utf8ToWide($pattern);
        $wOut = AvisCore::alloc(self::LIST_CAP * 2);
        if ($wDir === 0 || $wPat === 0 || $wOut === 0) {
            AvisCore::free($wDir);
            AvisCore::free($wPat);
            AvisCore::free($wOut);
            return [];
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisRoot_ListFolderW', $wDir, $wPat, $wOut, self::LIST_CAP);
            if ($ok === 0) {
                return [];
            }
            $raw = self::wideToUtf8($wOut, self::LIST_CAP);
            if ($raw === '') {
                return [];
            }
            $items = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
            return array_values(array_filter($items, static fn(string $v): bool => $v !== ''));
        } finally {
            AvisCore::free($wDir);
            AvisCore::free($wPat);
            AvisCore::free($wOut);
        }
    }

    public static function utf8ToWide(string $utf8): int
    {
        return (int) AvisCore::call('avis_dll.dll', 'AvisDll_Utf8ToWideAlloc', $utf8);
    }

    public static function wideToUtf8(int $wPtr, int $maxChars = 4096): string
    {
        if ($wPtr === 0) {
            return '';
        }
        $bytes = $maxChars * 4;
        $uBuf  = AvisCore::alloc($bytes);
        if ($uBuf === 0) {
            return '';
        }
        try {
            $len = (int) AvisCore::call('avis_dll.dll', 'AvisDll_WideToUtf8', $wPtr, $uBuf, $bytes);
            return $len > 0 ? AvisCore::readUtf8($uBuf, $bytes) : '';
        } finally {
            AvisCore::free($uBuf);
        }
    }
}
