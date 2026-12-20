<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

spl_autoload_register(static function (string $className): void {
    $file = __DIR__ . DIRECTORY_SEPARATOR . $className . '.php';
    if (is_file($file)) {
        require_once $file;
        return;
    }

    // Fallback in-memory definitions if individual mod files aren't saved to disk yet
    if ($className === 'AvisConsole' && !class_exists('AvisConsole', false)) {
        eval('
            final class AvisConsole {
                private const DLL = "avis_console.dll";
                public static function start(string $workDir = "", int $flags = 0): bool {
                    if (self::isRunning()) return true;
                    return (int) AvisCore::call(self::DLL, "AvisCon_StartSession", $workDir, $flags) !== 0;
                }
                public static function attach(int $hWnd, int $cdataPort = 1): bool {
                    return (int) AvisCore::call(self::DLL, "AvisCon_AttachToWindow", $hWnd, $cdataPort) !== 0;
                }
                public static function isRunning(): bool {
                    return (int) AvisCore::call(self::DLL, "AvisCon_IsRunning") !== 0;
                }
                public static function getPid(): int {
                    return (int) AvisCore::call(self::DLL, "AvisCon_GetPid");
                }
                public static function send(string $commandLine): int {
                    return (int) AvisCore::call(self::DLL, "AvisCon_WriteCmdA", $commandLine);
                }
                public static function readOutput(int $maxBytes = 16384): string {
                    $avail = (int) AvisCore::call(self::DLL, "AvisCon_AvailableBytes");
                    if ($avail <= 0) return "";
                    $cap = min($avail + 32, $maxBytes);
                    $buf = AvisCore::alloc($cap);
                    if ($buf === 0) return "";
                    try {
                        $n = (int) AvisCore::call(self::DLL, "AvisCon_ReadOutputA", $buf, $cap);
                        return $n > 0 ? AvisCore::readUtf8($buf, $n) : "";
                    } finally {
                        AvisCore::free($buf);
                    }
                }
                public static function clear(): void { AvisCore::call(self::DLL, "AvisCon_ClearBuffer"); }
                public static function shutdown(): void { AvisCore::call(self::DLL, "AvisCon_Shutdown"); }
            }
        ');
    }

    if ($className === 'AvisWs2' && !class_exists('AvisWs2', false)) {
        eval('
            final class AvisWs2 {
                private const DLL = "avis_ws2.dll";
                public static function init(): bool { return (int) AvisCore::call(self::DLL, "AvisWs2_Init") !== 0; }
                public static function httpGet(string $host, string $path = "/", int $port = 80, int $timeoutMs = 3000): string {
                    self::init();
                    $sock = (int) AvisCore::call(self::DLL, "AvisWs2_ConnectTcp", $host, $port);
                    if ($sock <= 0) return "";
                    try {
                        AvisCore::call(self::DLL, "AvisWs2_SetNonBlocking", $sock, 1);
                        AvisCore::call(self::DLL, "AvisWs2_SendText", $sock, "GET {$path} HTTP/1.1\r\nHost: {$host}\r\nConnection: close\r\n\r\n");
                        $out = "";
                        $end = microtime(true) + ($timeoutMs / 1000.0);
                        while (microtime(true) < $end) {
                            $buf = AvisCore::alloc(4096);
                            $n = (int) AvisCore::call(self::DLL, "AvisWs2_RecvText", $sock, $buf, 4096);
                            if ($n > 0) $out .= AvisCore::readUtf8($buf, $n);
                            AvisCore::free($buf);
                            if ($n <= 0) usleep(15000);
                        }
                        return $out;
                    } finally {
                        AvisCore::call(self::DLL, "AvisWs2_Close", $sock);
                    }
                }
            }
        ');
    }
});
