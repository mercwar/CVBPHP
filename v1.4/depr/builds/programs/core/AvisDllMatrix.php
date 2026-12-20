<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Real-Time DLL Matrix & Native x64 Call Router
 * Location: programs\core\AvisDllMatrix.php
 */
final class AvisDllMatrix
{
    public string $rootDir;
    public string $redistDir;
    public string $dllDir;
    public string $headerDir;
    public string $defDir;

    /** @var array<string, int> */
    private array $handles = [];

    /** @var array<string, int> */
    private array $procCache = [];

    /** @var array<int, true> */
    private array $allocations = [];

    /** @var string[] */
    private array $coreModules = [
        'avis_dll.dll',
        'cbord.dll',
        'avis_root.dll',
        'avis_fio.dll',
        'avis_tracker.dll',
        'avis_winctrl.dll',
        'avis_rich.dll',
        'avis_tree.dll',
        'avis_tab.dll',
        'avis_wv2.dll',
        'avis_console.dll',
        'avis_dos.dll',
        'avis_ws2.dll',
        'avis_json.dll',
        'avis_xml.dll',
        'avis_csv.dll',
        'avis_ini.dll',
        'avis_reg.dll',
        'avis_msvc.dll',
        'avis_sql.dll',
        'avis_zip.dll',
        'avis_pkg.dll',
        'avis_sign.dll',
        'avis_box.dll',
        'atdl.dll',
    ];

    public function __construct(string $rootDir)
    {
        $this->rootDir   = rtrim($rootDir, "\\/");
        $this->redistDir = $this->rootDir . '\\ext\\redist';
        $this->dllDir    = $this->redistDir . '\\dll';
        $this->headerDir = $this->redistDir . '\\header';
        $this->defDir    = $this->redistDir . '\\def';

        register_shutdown_function([$this, 'shutdown']);
    }

    /**
     * Loads and initializes all core CVBPHP DLL subsystems into the live matrix.
     *
     * @return array<string, bool>
     */
    public function bootAll(): array
    {
        $status = [];
        foreach ($this->coreModules as $dll) {
            $status[$dll] = ($this->load($dll) !== 0);
        }

        if ($status['avis_winctrl.dll'] ?? false) {
            $this->call('avis_winctrl.dll', 'AvisWinCtrl_Init');
        }
        if ($status['avis_tracker.dll'] ?? false) {
            $this->call('avis_tracker.dll', 'InitTrackerEngine');
        }
        if ($status['avis_ws2.dll'] ?? false) {
            $this->call('avis_ws2.dll', 'AvisWs2_Init');
        }
        if ($status['atdl.dll'] ?? false) {
            $this->call('atdl.dll', 'Atdl_Init');
        }

        return $status;
    }

    public function load(string $dllName): int
    {
        if (isset($this->handles[$dllName]) && $this->handles[$dllName] !== 0) {
            return $this->handles[$dllName];
        }

        $h = function_exists('avis_load_dll') ? (int) avis_load_dll($dllName) : 0;
        if ($h !== 0) {
            $this->handles[$dllName] = $h;
        }
        return $h;
    }

    public function isOnline(string $dllName): bool
    {
        return ($this->handles[$dllName] ?? 0) !== 0;
    }

    /**
     * @return array<string, int>
     */
    public function getMatrixStatus(): array
    {
        return $this->handles;
    }

    /**
     * Direct <= 8-argument call via avis_call_dll().
     */
    public function call(string $dllName, string $procName, mixed ...$args): mixed
    {
        $h = $this->load($dllName);
        if ($h === 0 || !function_exists('avis_call_dll')) {
            return false;
        }
        return avis_call_dll($h, $procName, ...$args);
    }

    /**
     * Unlimited-argument x64 native call via AvisDll_CallProc(fnAddr, argc, argv).
     */
    public function invoke(string $dllName, string $procName, int|string ...$args): int
    {
        $cacheKey = $dllName . '::' . $procName;
        $fnAddr   = $this->procCache[$cacheKey] ?? 0;

        if ($fnAddr === 0) {
            $fnAddr = (int) $this->call('avis_dll.dll', 'AvisDll_Resolve', $dllName, $procName);
            if ($fnAddr === 0) {
                return 0;
            }
            $this->procCache[$cacheKey] = $fnAddr;
        }

        $argc     = count($args);
        $argvPtr  = $argc > 0 ? $this->alloc($argc * 8) : 0;
        $tempPtrs = [];

        try {
            foreach ($args as $i => $arg) {
                if (is_string($arg)) {
                    $strPtr     = (int) $this->call('avis_dll.dll', 'AvisDll_Utf8Alloc', $arg);
                    $tempPtrs[] = $strPtr;
                    $this->writeI64($argvPtr, $i * 8, $strPtr);
                } else {
                    $this->writeI64($argvPtr, $i * 8, $arg);
                }
            }

            return (int) $this->call('avis_dll.dll', 'AvisDll_CallProc', $fnAddr, $argc, $argvPtr);
        } finally {
            foreach ($tempPtrs as $p) {
                $this->freeMem($p);
            }
            if ($argvPtr !== 0) {
                $this->freeMem($argvPtr);
            }
        }
    }

    public function win32(string $funcName, mixed ...$args): mixed
    {
        return $this->call('cbord.dll', 'Cbord_Invoke', $funcName, ...$args);
    }

    public function alloc(int $bytes): int
    {
        $ptr = (int) $this->call('avis_dll.dll', 'AvisDll_Alloc', $bytes);
        if ($ptr !== 0) {
            $this->call('avis_dll.dll', 'AvisDll_ZeroMem', $ptr, $bytes);
            $this->allocations[$ptr] = true;
        }
        return $ptr;
    }

    public function freeMem(int $ptr): void
    {
        if ($ptr !== 0) {
            $this->call('avis_dll.dll', 'AvisDll_FreeMem', $ptr);
            unset($this->allocations[$ptr]);
        }
    }

    public function readI32(int $ptr, int $offset = 0): int
    {
        return (int) $this->call('avis_dll.dll', 'AvisDll_ReadI32', $ptr, $offset);
    }

    public function writeI32(int $ptr, int $offset, int $val): void
    {
        $this->call('avis_dll.dll', 'AvisDll_WriteI32', $ptr, $offset, $val);
    }

    public function readI64(int $ptr, int $offset = 0): int
    {
        return (int) $this->call('avis_dll.dll', 'AvisDll_ReadI64', $ptr, $offset);
    }

    public function writeI64(int $ptr, int $offset, int $val): void
    {
        $this->call('avis_dll.dll', 'AvisDll_WriteI64', $ptr, $offset, $val);
    }

    public function readUtf8(int $ptr, int $maxBytes = 8192): string
    {
        if ($ptr === 0) {
            return '';
        }
        $chars = [];
        for ($i = 0; $i < $maxBytes; $i++) {
            $b = $this->readI32($ptr, $i) & 0xFF;
            if ($b === 0) {
                break;
            }
            $chars[] = chr($b);
        }
        return implode('', $chars);
    }

    public function shutdown(): void
    {
        foreach (array_keys($this->allocations) as $ptr) {
            $this->call('avis_dll.dll', 'AvisDll_FreeMem', $ptr);
        }
        $this->allocations = [];

        if ($this->isOnline('avis_ws2.dll')) {
            $this->call('avis_ws2.dll', 'AvisWs2_Shutdown');
        }
        if ($this->isOnline('avis_console.dll')) {
            $this->call('avis_console.dll', 'AvisCon_Shutdown');
        }
        if ($this->isOnline('avis_tracker.dll')) {
            $this->call('avis_tracker.dll', 'ShutdownTrackerEngine');
        }
    }
}
