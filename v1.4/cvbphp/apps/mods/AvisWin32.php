<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Standalone Win32 Constant & Function Invoker Class Mod
 * Wraps: cbord.dll (cbord.h)
 */
final class AvisWin32
{
    private const DLL = 'cbord.dll';

    public static function constant(string $name): int
    {
        return (int) AvisCore::call(self::DLL, 'Cbord_LookupConst', $name);
    }

    public static function __callStatic(string $funcName, array $args): mixed
    {
        return AvisCore::call(self::DLL, 'Cbord_Invoke', $funcName, ...$args);
    }
}
