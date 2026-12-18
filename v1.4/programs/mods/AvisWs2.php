<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Outbound Winsock2 Internet Client Class Mod
 * Wraps: avis_ws2.dll
 */
final class AvisWs2
{
    private const DLL = 'avis_ws2.dll';

    public static function init(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWs2_Init') !== 0;
    }

    public static function connect(string $host, int $port): int
    {
        self::init();
        return (int) AvisCore::call(self::DLL, 'AvisWs2_ConnectTcp', $host, $port);
    }

    public static function setNonBlocking(int $socket, bool $nonBlocking = true): void
    {
        if ($socket > 0) {
            AvisCore::call(self::DLL, 'AvisWs2_SetNonBlocking', $socket, $nonBlocking ? 1 : 0);
        }
    }

    public static function send(int $socket, string $data): int
    {
        if ($socket <= 0) {
            return -1;
        }
        return (int) AvisCore::call(self::DLL, 'AvisWs2_SendText', $socket, $data);
    }

    public static function recv(int $socket, int $maxBytes = 4096): string
    {
        if ($socket <= 0) {
            return '';
        }
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisWs2_RecvText', $socket, $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function close(int $socket): void
    {
        if ($socket > 0) {
            AvisCore::call(self::DLL, 'AvisWs2_Close', $socket);
        }
    }

    public static function httpGet(string $host, string $path = '/', int $port = 80, int $timeoutMs = 3000): string
    {
        $sock = self::connect($host, $port);
        if ($sock <= 0) {
            return '';
        }
        try {
            self::setNonBlocking($sock, true);
            $req = "GET {$path} HTTP/1.1\r\nHost: {$host}\r\nUser-Agent: CVBPHP/1.4\r\nConnection: close\r\n\r\n";
            self::send($sock, $req);

            $chunks   = [];
            $deadline = microtime(true) + ($timeoutMs / 1000.0);
            while (microtime(true) < $deadline) {
                $part = self::recv($sock, 4096);
                if ($part !== '') {
                    $chunks[] = $part;
                } else {
                    usleep(15000);
                }
            }
            return implode('', $chunks);
        } finally {
            self::close($sock);
        }
    }
}
