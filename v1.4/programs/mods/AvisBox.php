<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Diagnostic Report & Win32 Helper Mods
 * Wraps: avis_box.dll & cbord.dll
 */
final class AvisBox
{
    private const DLL = 'avis_box.dll';

    public static function show(string $title, string $message, string $footer = 'CVBPHP v1.4'): bool
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0] ?? [];
        $file   = (string) ($caller['file'] ?? __FILE__);
        $line   = (int) ($caller['line'] ?? __LINE__);

        $rc = AvisCore::call(self::DLL, 'AvisBox_ShowReportA', $title, $file, $line, $message, $footer);
        if ($rc !== false) {
            return true;
        }
        return AvisWin32::MessageBoxA(0, $message, $title, 0x40) !== false;
    }
}

