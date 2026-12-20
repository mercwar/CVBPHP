<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Nested Engine Runner, Stream & CData Bridge Mod
 * Wraps: avis_php.dll (avis_php.h)
 */
final class AvisPhpHost
{
    private const DLL = 'avis_php.dll';

    public static function setCData(string $binaryPayload): bool
    {
        if (function_exists('avis_set_cdata')) {
            return (bool) avis_set_cdata($binaryPayload);
        }
        return (int) AvisCore::call(self::DLL, 'AvisPhp_SetCData', $binaryPayload, strlen($binaryPayload)) !== 0;
    }

    public static function getCData(int $maxBytes = 65536): string
    {
        if (function_exists('avis_get_cdata')) {
            return (string) avis_get_cdata();
        }
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisPhp_GetCData', $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function writeStream(string $utf8Text): void
    {
        if (function_exists('avis_stream_write')) {
            avis_stream_write($utf8Text);
            return;
        }
        AvisCore::call(self::DLL, 'AvisPhp_StreamAppendUtf8', $utf8Text, strlen($utf8Text));
    }
}
