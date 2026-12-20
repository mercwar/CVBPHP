<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Handle & GUID Registry Class Mod
 * Wraps: avis_tracker.dll (avis_tracker.def)
 */
final class AvisTracker
{
    private const DLL = 'avis_tracker.dll';

    public const NS_USER   = 0;
    public const NS_KERNEL = 1;
    public const NS_GDI    = 2;
    public const NS_REG    = 3;
    public const NS_MODULE = 4;
    public const NS_ID64   = 5;

    public static function init(): bool
    {
        if ((int) AvisCore::call(self::DLL, 'AvisTrack_IsReady') !== 0) {
            return true;
        }
        return (int) AvisCore::call(self::DLL, 'InitTrackerEngine') !== 0;
    }

    public static function bind(string $guid, int $handleOrValue): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisTrack_BindGuidA', $guid, $handleOrValue) !== 0;
    }

    public static function resolve(string $guid): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTrack_ResolveGuidA', $guid);
    }

    public static function unbind(string $guid): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisTrack_UnbindGuidA', $guid) !== 0;
    }

    public static function count(int $namespace = self::NS_USER): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTrack_CountNamespace', $namespace);
    }

    public static function clear(int $namespace = self::NS_USER): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTrack_ClearNamespace', $namespace);
    }
}
