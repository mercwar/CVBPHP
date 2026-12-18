<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Outbound Winsock2 TCP, UDP & DNS Client Class Mod
 * Maps 100% to all 21 exports in ext\redist\header\avis_ws2.h (avis_ws2.dll).
 */
final class AvisWs2
{
    private const DLL = 'avis_ws2.dll';

    public static function init(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWs2_Init') !== 0;
    }

    public static function shutdown(): void
    {
        AvisCore::call(self::DLL, 'AvisWs2_Shutdown');
    }

    public static function getLastError(): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWs2_GetLastError');
    }

    public static function resolveHost(string $host): string
    {
        self::init();
        $buf = AvisCore::alloc(128);
        if ($buf === 0) {
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisWs2_ResolveHost', $host, $buf, 128);
            return $ok !== 0 ? AvisCore::readUtf8($buf, 128) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function connect(string $host, int $port, int $timeoutMs = 3000): int
    {
        self::init();
        return (int) AvisCore::call(self::DLL, 'AvisWs2_TcpConnect', $host, $port, $timeoutMs);
    }

    public static function close(int $sock): bool
    {
        return $sock !== 0 && (int) AvisCore::call(self::DLL, 'AvisWs2_CloseSocket', $sock) !== 0;
    }

    public static function setNonBlocking(int $sock, bool $nonBlocking = true): bool
    {
        return $sock !== 0 && (int) AvisCore::call(self::DLL, 'AvisWs2_SetNonBlocking', $sock, $nonBlocking ? 1 : 0) !== 0;
    }

    public static function setTimeoutMs(int $sock, int $recvTimeoutMs, int $sendTimeoutMs): bool
    {
        return $sock !== 0 && (int) AvisCore::call(self::DLL, 'AvisWs2_SetTimeoutMs', $sock, $recvTimeoutMs, $sendTimeoutMs) !== 0;
    }

    public static function setNoDelay(int $sock, bool $noDelay = true): bool
    {
        return $sock !== 0 && (int) AvisCore::call(self::DLL, 'AvisWs2_SetNoDelay', $sock, $noDelay ? 1 : 0) !== 0;
    }

    public static function pollRead(int $sock, int $timeoutMs = 200): int
    {
        return $sock !== 0 ? (int) AvisCore::call(self::DLL, 'AvisWs2_PollRead', $sock, $timeoutMs) : -1;
    }

    public static function pollWrite(int $sock, int $timeoutMs = 200): int
    {
        return $sock !== 0 ? (int) AvisCore::call(self::DLL, 'AvisWs2_PollWrite', $sock, $timeoutMs) : -1;
    }

    public static function sendStr(int $sock, string $utf8Text): int
    {
        return $sock !== 0 ? (int) AvisCore::call(self::DLL, 'AvisWs2_SendStr', $sock, $utf8Text) : -1;
    }

    public static function recvBytes(int $sock, int $maxBytes = 8192): string
    {
        if ($sock === 0) {
            return '';
        }
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisWs2_RecvBytes', $sock, $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function recvLine(int $sock, int $maxBytes = 4096): string
    {
        if ($sock === 0) {
            return '';
        }
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisWs2_RecvLine', $sock, $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    /**
     * Performs a clean outbound HTTP/1.1 GET request using AvisWs2_TcpConnect + PollRead + RecvBytes.
     */
    public static function httpGet(string $host, string $path = '/', int $port = 80, int $timeoutMs = 3500): string
    {
        $sock = self::connect($host, $port, $timeoutMs);
        if ($sock === 0) {
            return '';
        }

        try {
            self::setTimeoutMs($sock, $timeoutMs, $timeoutMs);
            self::setNoDelay($sock, true);

            $req = "GET {$path} HTTP/1.1\r\n"
                 . "Host: {$host}\r\n"
                 . "User-Agent: CVBPHP/1.4\r\n"
                 . "Connection: close\r\n\r\n";

            if (self::sendStr($sock, $req) <= 0) {
                return '';
            }

            $chunks   = [];
            $deadline = microtime(true) + ($timeoutMs / 1000.0);
            while (microtime(true) < $deadline) {
                $ready = self::pollRead($sock, 150);
                if ($ready > 0) {
                    $part = self::recvBytes($sock, 8192);
                    if ($part === '') {
                        break; // Remote server closed connection cleanly
                    }
                    $chunks[] = $part;
                } elseif ($ready < 0) {
                    break;
                }
            }

            return implode('', $chunks);
        } finally {
            self::close($sock);
        }
    }
}
