<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Real-Time DOS Console & Outbound Winsock2 Internet Client Bus
 * Location: programs\core\AvisRealtimeBus.php
 */
final class AvisRealtimeBus
{
    private AvisDllMatrix $matrix;
    private int $outboundSocket = 0;
    private string $remoteHost  = '';
    private int $remotePort     = 0;

    public function __construct(AvisDllMatrix $matrix)
    {
        $this->matrix = $matrix;
    }

    /**
     * Boots the background DOS console session and verifies outbound Winsock2 readiness.
     */
    public function start(int $hwndIde): string
    {
        $log = [];

        // 1. Start headless DOS console session (avis_console.dll)
        if ($this->matrix->isOnline('avis_console.dll')) {
            if ((int) $this->matrix->call('avis_console.dll', 'AvisCon_IsRunning') === 0) {
                $this->matrix->call('avis_console.dll', 'AvisCon_StartSession', $this->matrix->rootDir, 0);
            }
            $this->matrix->call('avis_console.dll', 'AvisCon_AttachToWindow', $hwndIde, 1);
            $pid   = (int) $this->matrix->call('avis_console.dll', 'AvisCon_GetPid');
            $log[] = sprintf('[DOS_BUS] Attached to console session (PID %d)', $pid);
        } else {
            $log[] = '[DOS_BUS] avis_console.dll offline';
        }

        // 2. Verify outbound Winsock2 stack (no inbound listener)
        if ($this->matrix->isOnline('avis_ws2.dll')) {
            $log[] = '[WS2_OUT] Winsock2 outbound client ready (no inbound ports opened)';
        } else {
            $log[] = '[WS2_OUT] avis_ws2.dll offline';
        }

        return implode("\r\n", $log);
    }

    /**
     * Opens an outbound TCP connection to an external internet server (e.g., 'example.com', 80).
     */
    public function connect(string $host, int $port): bool
    {
        $this->disconnect();

        if (!$this->matrix->isOnline('avis_ws2.dll')) {
            return false;
        }

        $sock = (int) $this->matrix->call('avis_ws2.dll', 'AvisWs2_ConnectTcp', $host, $port);
        if ($sock <= 0) {
            return false;
        }

        $this->outboundSocket = $sock;
        $this->remoteHost     = $host;
        $this->remotePort     = $port;
        $this->matrix->call('avis_ws2.dll', 'AvisWs2_SetNonBlocking', $this->outboundSocket, 1);
        return true;
    }

    /**
     * Sends raw text or HTTP/TCP payload over the active outbound socket.
     */
    public function send(string $payload): int
    {
        if ($this->outboundSocket <= 0 || !$this->matrix->isOnline('avis_ws2.dll')) {
            return -1;
        }
        return (int) $this->matrix->call('avis_ws2.dll', 'AvisWs2_SendText', $this->outboundSocket, $payload);
    }

    /**
     * Performs a clean one-shot outbound HTTP GET request to an internet host.
     */
    public function httpGet(string $host, string $path = '/', int $port = 80, int $timeoutMs = 3000): string
    {
        if (!$this->connect($host, $port)) {
            return "[WS2_OUT] Failed to connect to {$host}:{$port}";
        }

        $req = "GET {$path} HTTP/1.1\r\n"
             . "Host: {$host}\r\n"
             . "User-Agent: CVBPHP/1.4\r\n"
             . "Connection: close\r\n\r\n";

        $this->send($req);

        $chunks   = [];
        $deadline = microtime(true) + ($timeoutMs / 1000.0);
        while (microtime(true) < $deadline) {
            $rx = $this->recvAvailable();
            if ($rx !== '') {
                $chunks[] = $rx;
            } else {
                $this->matrix->win32('Sleep', 15);
            }
        }

        $this->disconnect();
        return implode('', $chunks);
    }

    public function disconnect(): void
    {
        if ($this->outboundSocket > 0 && $this->matrix->isOnline('avis_ws2.dll')) {
            $this->matrix->call('avis_ws2.dll', 'AvisWs2_Close', $this->outboundSocket);
        }
        $this->outboundSocket = 0;
        $this->remoteHost     = '';
        $this->remotePort     = 0;
    }

    /**
     * Sends a command into the live DOS session.
     */
    /**
     * Validates, expands custom avis_dos.dll templates, and writes into the live DOS session.
     */
    public function sendDosCommand(string $rawCmd): string
    {
        if (!$this->matrix->isOnline('avis_console.dll')) {
            return '[DOS_ERR] avis_console.dll offline';
        }

        $finalCmd = trim($rawCmd);

        if ($this->matrix->isOnline('avis_dos.dll')) {
            $outCap = 8192;
            $outBuf = $this->matrix->alloc($outCap);
            if ($outBuf !== 0) {
                try {
                    // Split "commandName args..." to check if a custom template exists in avis_dos.dll
                    $parts   = preg_split('/\s+/', $finalCmd, 2) ?: [];
                    $cmdName = $parts[0] ?? '';
                    $cmdArgs = $parts[1] ?? '';

                    $built = (int) $this->matrix->call('avis_dos.dll', 'AvisDos_BuildCommand', $cmdName, $cmdArgs, $outBuf, $outCap);
                    if ($built !== 0) {
                        $expanded = $this->matrix->readUtf8($outBuf, $outCap);
                        if ($expanded !== '') {
                            $finalCmd = $expanded;
                        }
                    }

                    // Normalize batch syntax if multi-line or chained
                    $this->matrix->call('avis_dll.dll', 'AvisDll_ZeroMem', $outBuf, $outCap);
                    $norm = (int) $this->matrix->call('avis_dos.dll', 'AvisDos_NormalizeBatch', $finalCmd, $outBuf, $outCap);
                    if ($norm !== 0) {
                        $normalized = $this->matrix->readUtf8($outBuf, $outCap);
                        if ($normalized !== '') {
                            $finalCmd = $normalized;
                        }
                    }
                } finally {
                    $this->matrix->freeMem($outBuf);
                }
            }

            if ((int) $this->matrix->call('avis_dos.dll', 'AvisDos_Validate', $finalCmd) === 0) {
                return "[DOS_BLOCKED] Validation failed for: {$finalCmd}";
            }
        }

        $this->matrix->call('avis_console.dll', 'AvisCon_WriteCmdA', $finalCmd);
        return $finalCmd;
    }


    /**
     * Non-blocking poll for DOS stdout and any incoming data on the active outbound socket.
     *
     * @return array{dos: string, ws2: string[]}
     */
    public function poll(): array
    {
        $dosOut      = '';
        $ws2Messages = [];

        // 1. Poll DOS console output
        if ($this->matrix->isOnline('avis_console.dll')) {
            $avail = (int) $this->matrix->call('avis_console.dll', 'AvisCon_AvailableBytes');
            if ($avail > 0) {
                $readCap = min($avail + 32, 32768);
                $buf     = $this->matrix->alloc($readCap);
                if ($buf !== 0) {
                    try {
                        $n = (int) $this->matrix->call('avis_console.dll', 'AvisCon_ReadOutputA', $buf, $readCap);
                        if ($n > 0) {
                            $dosOut = $this->matrix->readUtf8($buf, $n);
                        }
                    } finally {
                        $this->matrix->freeMem($buf);
                    }
                }
            }
        }

        // 2. Poll active outbound server connection (if connected)
        if ($this->outboundSocket > 0) {
            $rx = $this->recvAvailable();
            if ($rx !== '') {
                $ws2Messages[] = "[{$this->remoteHost}:{$this->remotePort}] " . trim($rx);
            }
        }

        return ['dos' => $dosOut, 'ws2' => $ws2Messages];
    }

    private function recvAvailable(): string
    {
        if ($this->outboundSocket <= 0 || !$this->matrix->isOnline('avis_ws2.dll')) {
            return '';
        }

        $rxBuf = $this->matrix->alloc(4096);
        if ($rxBuf === 0) {
            return '';
        }

        try {
            $rxBytes = (int) $this->matrix->call('avis_ws2.dll', 'AvisWs2_RecvText', $this->outboundSocket, $rxBuf, 4096);
            return $rxBytes > 0 ? $this->matrix->readUtf8($rxBuf, $rxBytes) : '';
        } finally {
            $this->matrix->freeMem($rxBuf);
        }
    }
}
