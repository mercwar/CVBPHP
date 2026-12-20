<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — FireGem Studio Controller Class (With Live Working-Set RAM Meter)
 * Location: programs\examples\firegem\FireGemStudio.php
 */
final class FireGemStudio
{
    private FireGemEngine $engine;
    private ?FireGemStudioWindow $window = null;

    /** @var array<string, mixed> */
    private array $app;

    private bool $engineInitialized = false;
    private string $modelStateText  = 'UNLOADED';

    /**
     * @param array<string, mixed> $appConfig
     */
    public function __construct(FireGemEngine $engine, array $appConfig)
    {
        $this->engine = $engine;
        $this->app    = $appConfig;
    }

    public function getWindow(): ?FireGemStudioWindow
    {
        return $this->window;
    }

    public function isOpen(): bool
    {
        return $this->window !== null && $this->window->isOpen();
    }

    public function launch(): void
    {
        if ($this->isOpen()) {
            $this->window?->focus();
            return;
        }

        $this->window = new FireGemStudioWindow($this);

        if (!$this->window->create()) {
            $this->stream('Failed to create FireGem Studio window.');
            return;
        }

        $hwndMain  = $this->window->getHwnd();
        $sessionId = (int) $this->app['session_id'];

        $this->refreshStatusBar();
        $this->log('FireGem Studio window active | HWND: 0x' . dechex($hwndMain) . ' | Session ID: ' . $sessionId);
        $this->window->appendChatLine('FireGem: Click "Load Model" above, then type a message and press Enter or click "Send".');

        $this->window->runMessageLoop();

        if ((int) ($GLOBALS['AVIS_MDICLIENT_HWND'] ?? 0) === 0 && $this->engineInitialized) {
            $this->engine->shutdown();
            $this->engineInitialized = false;
        }
    }

    public function tick(): bool
    {
        if ($this->window === null) {
            return false;
        }

        if (!$this->window->tick()) {
            if ($this->engineInitialized) {
                $this->engine->shutdown();
                $this->engineInitialized = false;
            }
            $this->window = null;
            return false;
        }

        return true;
    }

    public function triggerChatSend(): void
    {
        $this->window?->triggerSend();
    }

    private function ensureEngineReady(): bool
    {
        if ($this->engineInitialized) {
            return true;
        }

        $sessionId = (int) $this->app['session_id'];
        $hwndMain  = $this->window ? $this->window->getHwnd() : 0;

        if (!$this->engine->initSession($sessionId, $hwndMain)) {
            $this->log('Error: Failed to initialize firegem.dll.');
            return false;
        }

        $this->engineInitialized = true;
        $this->log('firegem.dll initialized & synced to CData.');
        return true;
    }

    private function getWorkingSetMB(): float
    {
        $hProc = (int) AvisWin32::GetCurrentProcess();
        if ($hProc === 0) {
            return 0.0;
        }

        $cb  = 72;
        $buf = AvisDll::alloc($cb);
        if ($buf === 0) {
            return 0.0;
        }

        try {
            AvisDll::writeI32($buf, 0, $cb);
            $ok = (int) AvisRuntime::callDll('psapi.dll', 'GetProcessMemoryInfo', $hProc, $buf, $cb);
            if ($ok === 0) {
                $ok = (int) AvisRuntime::callDll('kernel32.dll', 'K32GetProcessMemoryInfo', $hProc, $buf, $cb);
            }
            if ($ok === 0) {
                return 0.0;
            }

            $lo = AvisDll::readI32($buf, 16) & 0xFFFFFFFF;
            $hi = AvisDll::readI32($buf, 20) & 0xFFFFFFFF;
            $workingSetBytes = ($hi << 32) | $lo;

            return round($workingSetBytes / (1024 * 1024), 1);
        } finally {
            AvisDll::freeMem($buf);
        }
    }

    private function refreshStatusBar(): void
    {
        $sessionId = (int) $this->app['session_id'];
        $ramMb     = $this->getWorkingSetMB();
        $ramLabel  = $ramMb > 0 ? " | RAM: {$ramMb} MB" : '';
        $this->window?->setStatusText("Session: {$sessionId} | {$this->modelStateText}{$ramLabel}");
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->app;
    }

    public function onProbeClicked(): void
    {
        if (!$this->ensureEngineReady()) {
            return;
        }

        $stats = $this->engine->probeHardware(
            (string) $this->app['primary_drive'],
            (string) $this->app['secondary_drive']
        );

        $this->refreshStatusBar();
        $this->log(
            "Probe: RAM {$stats['avail_ram_mb']}/{$stats['total_ram_mb']} MB"
            . " | Pagefile {$stats['avail_pagefile_mb']}/{$stats['total_pagefile_mb']} MB"
            . " | C:\\ {$stats['primary_free_mb']} MB free"
            . " | E:\\ {$stats['secondary_free_mb']} MB free"
            . " | {$stats['logical_cores']} Cores"
        );
    }

    public function onLoadModelClicked(string $modelPath): void
    {
        if (!$this->ensureEngineReady()) {
            return;
        }

        $cleanPath = trim($modelPath);
        if ($cleanPath === '') {
            $this->log('Error: Enter a valid GGUF file path first.');
            return;
        }

        $this->log('Optimizing local settings & loading: ' . $cleanPath);
        $res = $this->engine->loadModel(
            $cleanPath,
            (string) $this->app['primary_drive'],
            (string) $this->app['secondary_drive']
        );

        if (!empty($res['ok'])) {
            $nCtx      = (int) $res['n_ctx'];
            $handleHex = dechex((int) $res['model_handle']);
            $modelHex  = dechex((int) $res['llama_model']);
            $ctxHex    = dechex((int) $res['llama_context']);

            $this->modelStateText = "READY (ctx={$nCtx})";
            $this->refreshStatusBar();
            $this->log("LOADED | Handle: 0x{$handleHex} | llama_model*: 0x{$modelHex} | llama_ctx*: 0x{$ctxHex}");
            $this->window?->appendChatLine('System: Model loaded and ready to chat.');
        } else {
            $this->log('Model Load Failed: ' . (string) ($res['error'] ?? 'Unknown error'));
        }
    }

    public function onUnloadModelClicked(): void
    {
        if ($this->engineInitialized && $this->engine->getModelHandle() !== 0) {
            $this->engine->unloadModel();
            $this->modelStateText = 'UNLOADED';
            $this->refreshStatusBar();
            $this->log('Model unloaded and CData handles cleared.');
        }
    }

    public function onActivatePromptClicked(string $promptText): void
    {
        if (!$this->ensureEngineReady()) {
            return;
        }

        $ok = $this->engine->activatePrompt('studio.active', $promptText);
        $this->log($ok ? 'Prompt synced to Session CData (' . strlen($promptText) . ' bytes).' : 'Failed to activate prompt.');
    }

    public function onTriggerEventClicked(string $eventName): void
    {
        if (!$this->ensureEngineReady()) {
            return;
        }

        $cleanEvent = trim($eventName);
        if ($cleanEvent === '') {
            return;
        }

        $evId = $this->engine->registerAndTriggerEvent(
            $cleanEvent,
            (int) $this->app['session_id'],
            $this->engine->getModelHandle()
        );
        $this->log("Triggered AVIS Event '{$cleanEvent}' (ID: 0x" . dechex($evId) . ')');
    }

    public function onSendChatClicked(string $userMessage): void
    {
        $cleanMsg = trim($userMessage);
        if ($cleanMsg === '') {
            return;
        }

        if (!$this->ensureEngineReady()) {
            return;
        }

        $this->window?->clearChatInput();
        $this->window?->appendChatLine('You: ' . $cleanMsg);
        $this->log('Generating reply (' . strlen($cleanMsg) . ' byte prompt)...');

        $res = $this->engine->generateReply($cleanMsg, 256);
        $this->refreshStatusBar();

        if (!empty($res['ok'])) {
            $reply = (string) ($res['reply'] ?? '');
            $normalizedReply = str_replace(["\r\n", "\n"], "\r\n", $reply);
            $this->window?->appendChatLine('FireGem: ' . ($normalizedReply !== '' ? $normalizedReply : '(empty response)'));
            $this->log('Reply generated (' . strlen($reply) . ' bytes).');
        } else {
            $err = (string) ($res['error'] ?? 'Generation failed');
            $this->window?->appendChatLine('FireGem [Error]: ' . $err);
            $this->log('Generate Error: ' . $err);
        }
    }

    public function onNativeEventReceived(int $eventId, int $payloadPtr): void
    {
        $this->log('WM_FG_EVENT_TRIGGER | EventID: 0x' . dechex($eventId) . ' | Payload: 0x' . dechex($payloadPtr));
    }

    public function log(string $line): void
    {
        $tsLine = '[' . date('H:i:s') . '] ' . $line;
        $this->stream($tsLine);
        $this->window?->appendLogLine($tsLine);
    }

    private function stream(string $line): void
    {
        if (function_exists('avis_stream_write')) {
            avis_stream_write($line . "\n");
        }
    }
}