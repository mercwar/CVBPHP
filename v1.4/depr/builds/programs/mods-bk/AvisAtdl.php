<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisRoot.php';

/**
 * CVBPHP v1.4 — Everyday Process, Thread, Fiber & Timeout Class Mod
 * Wraps: atdl.dll (atdl.def)
 */
final class AvisAtdl
{
    private const DLL = 'atdl.dll';

    public static function init(): bool
    {
        if ((int) AvisCore::call(self::DLL, 'Atdl_IsReady') !== 0) {
            return true;
        }
        return (int) AvisCore::call(self::DLL, 'Atdl_Init') !== 0;
    }

    public static function spawnProcess(string $cmdLine, string $workDir = '', int $flags = 0, int $timeoutMs = 5000): int
    {
        $wCmd = AvisRoot::utf8ToWide($cmdLine);
        $wDir = $workDir !== '' ? AvisRoot::utf8ToWide($workDir) : 0;
        if ($wCmd === 0) {
            AvisCore::free($wDir);
            return -1;
        }
        try {
            return (int) AvisCore::call(self::DLL, 'Atdl_SpawnProcessW', $wCmd, $wDir, $flags, $timeoutMs);
        } finally {
            AvisCore::free($wCmd);
            AvisCore::free($wDir);
        }
    }

    public static function waitSlot(int $slot, int $timeoutMs = 5000): int
    {
        return (int) AvisCore::call(self::DLL, 'Atdl_WaitSlot', $slot, $timeoutMs);
    }

    public static function getSlotOutput(int $slot, int $maxChars = 32768): string
    {
        $wBuf = AvisCore::alloc($maxChars * 2);
        if ($wBuf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'Atdl_GetSlotOutputW', $slot, $wBuf, $maxChars);
            return $n > 0 ? AvisRoot::wideToUtf8($wBuf, $maxChars) : '';
        } finally {
            AvisCore::free($wBuf);
        }
    }

    public static function releaseSlot(int $slot): bool
    {
        return (int) AvisCore::call(self::DLL, 'Atdl_ReleaseSlot', $slot) !== 0;
    }

    public static function pumpMessages(int $maxMessages = 64): int
    {
        return (int) AvisCore::call(self::DLL, 'Atdl_PumpMessages', $maxMessages);
    }
}
