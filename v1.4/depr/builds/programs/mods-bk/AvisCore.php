<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Core DLL Loader, Memory & Unlimited-Arg x64 Call Bridge
 * Location: programs\mods\AvisCore.php
 */
final class AvisCore
{
    /** @var array<string, int> */
    private static array $modules = [];

    /** @var array<string, int> */
    private static array $procs = [];

    /** @var array<int, true> */
    private static array $allocs = [];

    private static bool $shutdownRegistered = false;

    public static function load(string $dllName): int
    {
        if (!self::$shutdownRegistered) {
            register_shutdown_function([self::class, 'cleanup']);
            self::$shutdownRegistered = true;
        }

        if (isset(self::$modules[$dllName]) && self::$modules[$dllName] !== 0) {
            return self::$modules[$dllName];
        }

        $h = function_exists('avis_load_dll') ? (int) avis_load_dll($dllName) : 0;
        if ($h !== 0) {
            self::$modules[$dllName] = $h;
        }
        return $h;
    }

    /**
     * Direct call for exports with <= 8 arguments.
     */
    public static function call(string $dllName, string $procName, mixed ...$args): mixed
    {
        $h = self::load($dllName);
        if ($h === 0 || !function_exists('avis_call_dll')) {
            return false;
        }
        return avis_call_dll($h, $procName, ...$args);
    }

    /**
     * Unlimited-argument x64 call via avis_dll.dll (AvisDll_CallProc).
     */
    public static function invoke(string $dllName, string $procName, int|string ...$args): int
    {
        $key    = $dllName . '::' . $procName;
        $fnAddr = self::$procs[$key] ?? 0;

        if ($fnAddr === 0) {
            $fnAddr = (int) self::call('avis_dll.dll', 'AvisDll_Resolve', $dllName, $procName);
            if ($fnAddr === 0) {
                return 0;
            }
            self::$procs[$key] = $fnAddr;
        }

        $argc     = count($args);
        $argvPtr  = $argc > 0 ? self::alloc($argc * 8) : 0;
        $tempPtrs = [];

        try {
            foreach ($args as $i => $arg) {
                if (is_string($arg)) {
                    $strPtr     = (int) self::call('avis_dll.dll', 'AvisDll_Utf8Alloc', $arg);
                    $tempPtrs[] = $strPtr;
                    self::writeI64($argvPtr, $i * 8, $strPtr);
                } else {
                    self::writeI64($argvPtr, $i * 8, $arg);
                }
            }
            return (int) self::call('avis_dll.dll', 'AvisDll_CallProc', $fnAddr, $argc, $argvPtr);
        } finally {
            foreach ($tempPtrs as $p) {
                self::free($p);
            }
            if ($argvPtr !== 0) {
                self::free($argvPtr);
            }
        }
    }

    public static function alloc(int $bytes): int
    {
        $ptr = (int) self::call('avis_dll.dll', 'AvisDll_Alloc', $bytes);
        if ($ptr !== 0) {
            self::call('avis_dll.dll', 'AvisDll_ZeroMem', $ptr, $bytes);
            self::$allocs[$ptr] = true;
        }
        return $ptr;
    }

    public static function free(int $ptr): void
    {
        if ($ptr !== 0) {
            self::call('avis_dll.dll', 'AvisDll_FreeMem', $ptr);
            unset(self::$allocs[$ptr]);
        }
    }

    public static function readI32(int $ptr, int $offset = 0): int
    {
        return (int) self::call('avis_dll.dll', 'AvisDll_ReadI32', $ptr, $offset);
    }

    public static function writeI32(int $ptr, int $offset, int $val): void
    {
        self::call('avis_dll.dll', 'AvisDll_WriteI32', $ptr, $offset, $val);
    }

    public static function readI64(int $ptr, int $offset = 0): int
    {
        return (int) self::call('avis_dll.dll', 'AvisDll_ReadI64', $ptr, $offset);
    }

    public static function writeI64(int $ptr, int $offset, int $val): void
    {
        self::call('avis_dll.dll', 'AvisDll_WriteI64', $ptr, $offset, $val);
    }

    public static function readUtf8(int $ptr, int $maxBytes = 8192): string
    {
        if ($ptr === 0) {
            return '';
        }
        $chars = [];
        for ($i = 0; $i < $maxBytes; $i++) {
            $b = self::readI32($ptr, $i) & 0xFF;
            if ($b === 0) {
                break;
            }
            $chars[] = chr($b);
        }
        return implode('', $chars);
    }

    public static function cleanup(): void
    {
        foreach (array_keys(self::$allocs) as $ptr) {
            self::call('avis_dll.dll', 'AvisDll_FreeMem', $ptr);
        }
        self::$allocs = [];
    }
}
