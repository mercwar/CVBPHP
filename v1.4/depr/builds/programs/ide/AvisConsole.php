<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday DOS Console Session Class Mod
 * Wraps: avis_console.dll (avis_console.def)
 */
final class AvisConsole
{
    private const DLL = 'avis_console.dll';

    public static function start(string $workDir = '', int $flags = 0): bool
    {
        if (self::isRunning()) {
            return true;
        }
        return (int) AvisCore::call(self::DLL, 'AvisCon_StartSession', $workDir, $flags) !== 0;
    }

    public static function attach(int $hWnd, int $cdataPort = 1): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisCon_AttachToWindow', $hWnd, $cdataPort) !== 0;
    }

    public static function isRunning(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisCon_IsRunning') !== 0;
    }

    public static function getPid(): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisCon_GetPid');
    }

    public static function send(string $commandLine): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisCon_WriteCmdA', $commandLine);
    }

    public static function readOutput(int $maxBytes = 16384): string
    {
        $avail = (int) AvisCore::call(self::DLL, 'AvisCon_AvailableBytes');
        if ($avail <= 0) {
            return '';
        }

        $cap = min($avail + 32, $maxBytes);
        $buf = AvisCore::alloc($cap);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisCon_ReadOutputA', $buf, $cap);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function clear(): void
    {
        AvisCore::call(self::DLL, 'AvisCon_ClearBuffer');
    }

    public static function shutdown(): void
    {
        AvisCore::call(self::DLL, 'AvisCon_Shutdown');
    }
}
