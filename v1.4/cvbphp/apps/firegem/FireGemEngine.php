<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — firegem.dll Session, Hardware Tuner, Model & Chat Inference Bridge
 */
final class FireGemEngine
{
    private const SIZEOF_FG_SYS_PROFILE = 56;
    private const SIZEOF_FG_RUN_CONFIG  = 64;

    private const PROF_TOTAL_RAM_MB      = 0;
    private const PROF_AVAIL_RAM_MB      = 8;
    private const PROF_TOTAL_PAGEFILE_MB = 16;
    private const PROF_AVAIL_PAGEFILE_MB = 24;
    private const PROF_PRIMARY_FREE_MB   = 32;
    private const PROF_SECONDARY_FREE_MB = 40;
    private const PROF_LOGICAL_CORES     = 48;

    private string $dllPath;
    private int $modelHandle = 0;

    public function __construct(string $redistDllDir)
    {
        $this->dllPath = rtrim($redistDllDir, '\\/') . '\\firegem.dll';
    }

    public function initSession(int $sessionId, int $targetHwnd): bool
    {
        if (AvisRuntime::loadDll($this->dllPath) === 0) {
            return false;
        }
        if ((int) AvisRuntime::callDll($this->dllPath, 'firegem_isready') !== 1) {
            return false;
        }
        return (int) AvisRuntime::callDll($this->dllPath, 'firegem_init', $sessionId, $targetHwnd) === 1;
    }

    /**
     * @return array<string, int>
     */
    public function probeHardware(string $primaryDrive = 'C:\\', string $secondaryDrive = 'E:\\'): array
    {
        $profPtr = AvisDll::alloc(self::SIZEOF_FG_SYS_PROFILE);

        AvisRuntime::callDll($this->dllPath, 'firegem_probe_system', $primaryDrive, $secondaryDrive, $profPtr);

        $stats = [
            'total_ram_mb'      => AvisDll::readI64($profPtr, self::PROF_TOTAL_RAM_MB),
            'avail_ram_mb'      => AvisDll::readI64($profPtr, self::PROF_AVAIL_RAM_MB),
            'total_pagefile_mb' => AvisDll::readI64($profPtr, self::PROF_TOTAL_PAGEFILE_MB),
            'avail_pagefile_mb' => AvisDll::readI64($profPtr, self::PROF_AVAIL_PAGEFILE_MB),
            'primary_free_mb'   => AvisDll::readI64($profPtr, self::PROF_PRIMARY_FREE_MB),
            'secondary_free_mb' => AvisDll::readI64($profPtr, self::PROF_SECONDARY_FREE_MB),
            'logical_cores'     => AvisDll::readI32($profPtr, self::PROF_LOGICAL_CORES),
        ];

        AvisDll::freeMem($profPtr);
        return $stats;
    }

    /**
     * @return array<string, int|bool|string>
     */
    public function loadModel(string $modelPath, string $primaryDrive = 'C:\\', string $secondaryDrive = 'E:\\'): array
    {
        if ($this->modelHandle !== 0) {
            $this->unloadModel();
        }

        $profPtr = AvisDll::alloc(self::SIZEOF_FG_SYS_PROFILE);
        $cfgPtr  = AvisDll::alloc(self::SIZEOF_FG_RUN_CONFIG);

        AvisRuntime::callDll($this->dllPath, 'firegem_probe_system', $primaryDrive, $secondaryDrive, $profPtr);
        $sizeMb = is_file($modelPath) ? (int) floor((float) filesize($modelPath) / (1024.0 * 1024.0)) : 0;
        AvisRuntime::callDll($this->dllPath, 'firegem_config_optimize', $cfgPtr, $profPtr, $sizeMb);

        $handle = (int) AvisRuntime::callDll($this->dllPath, 'firegem_model_load', $modelPath, $cfgPtr);

        AvisDll::freeMem($cfgPtr);
        AvisDll::freeMem($profPtr);

        if ($handle !== 0 && (int) AvisRuntime::callDll($this->dllPath, 'firegem_model_is_loaded', $handle) === 1) {
            $this->modelHandle = $handle;
            AvisRuntime::callDll($this->dllPath, 'firegem_session_sync_cdata');

            return [
                'ok'            => true,
                'model_handle'  => $handle,
                'llama_model'   => (int) AvisRuntime::callDll($this->dllPath, 'firegem_get_llama_model', $handle),
                'llama_context' => (int) AvisRuntime::callDll($this->dllPath, 'firegem_get_llama_context', $handle),
                'n_ctx'         => (int) AvisRuntime::callDll($this->dllPath, 'firegem_model_n_ctx', $handle),
                'size_bytes'    => (int) AvisRuntime::callDll($this->dllPath, 'firegem_model_size_bytes', $handle),
            ];
        }

        return [
            'ok'    => false,
            'error' => $this->getLastError(),
        ];
    }

    /**
     * Runs local autoregressive inference on the active GGUF model.
     *
     * @return array{ok: bool, reply?: string, error?: string}
     */
    /**
     * Runs local autoregressive inference on the active GGUF model.
     *
     * @return array{ok: bool, reply?: string, error?: string}
     */
    /**
     * Runs local autoregressive inference on the active GGUF model.
     *
     * @return array{ok: bool, reply?: string, error?: string}
     */
    public function generateReply(string $userMessage, int $maxTokens = 256): array
    {
        if ($this->modelHandle === 0) {
            return ['ok' => false, 'error' => 'Load a GGUF model first before chatting.'];
        }

        $maxBytes = 16384;
        $outBuf   = AvisDll::alloc($maxBytes);

        $written = (int) AvisRuntime::callDll(
            $this->dllPath,
            'firegem_generate',
            $this->modelHandle,
            $userMessage,
            $outBuf,
            $maxBytes
        );

        $chars = [];
        $scanLimit = ($written > 0 && $written < $maxBytes) ? $written : 1024;
        for ($off = 0; $off < $scanLimit; $off += 4) {
            $word = AvisDll::readI32($outBuf, $off);
            for ($s = 0; $s < 4; $s++) {
                $b = ($word >> ($s * 8)) & 0xFF;
                if ($b === 0) {
                    break 2;
                }
                $chars[] = chr($b);
            }
        }

        AvisDll::freeMem($outBuf);
        $text = trim(implode('', $chars));

        if ($written < 0) {
            return ['ok' => false, 'error' => ($text !== '' ? $text : $this->getLastError())];
        }

        return [
            'ok'    => true,
            'reply' => $text !== '' ? $text : "[Diag] returned {$written} bytes",
        ];
    }





    public function unloadModel(): void
    {
        if ($this->modelHandle !== 0) {
            AvisRuntime::callDll($this->dllPath, 'firegem_model_unload', $this->modelHandle);
            $this->modelHandle = 0;
        }
    }

    public function getModelHandle(): int
    {
        return $this->modelHandle;
    }

    public function activatePrompt(string $promptName, string $promptText): bool
    {
        return (int) AvisRuntime::callDll($this->dllPath, 'firegem_prompt_load_text', $promptName, $promptText) === 1;
    }

    public function registerAndTriggerEvent(string $eventName, int $sessionId, int $payloadPtr = 0): int
    {
        $evId = (int) AvisRuntime::callDll($this->dllPath, 'firegem_event_register', $eventName, 0, $sessionId);
        AvisRuntime::callDll($this->dllPath, 'firegem_event_trigger', $eventName, $payloadPtr);
        return $evId;
    }

    public function getLastError(): string
    {
        $errPtr = (int) AvisRuntime::callDll($this->dllPath, 'firegem_last_error');
        if ($errPtr === 0) {
            return '';
        }
        $chars = [];
        for ($off = 0; $off < 512; $off += 4) {
            $word = AvisDll::readI32($errPtr, $off);
            for ($s = 0; $s < 4; $s++) {
                $byte = ($word >> ($s * 8)) & 0xFF;
                if ($byte === 0) {
                    return implode('', $chars);
                }
                $chars[] = chr($byte);
            }
        }
        return implode('', $chars);
    }

    public function shutdown(): void
    {
        $this->unloadModel();
        AvisRuntime::callDll($this->dllPath, 'firegem_shutdown');
    }
}
