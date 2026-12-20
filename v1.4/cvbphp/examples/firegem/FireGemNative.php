<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — Native Zend SAPI & avis_dll.dll Bridge
 */
final class FireGemNative
{
    public const AVIS_DLL = 'avis_dll.dll';
    public const USER32   = 'user32.dll';
    public const KERNEL32 = 'kernel32.dll';
    public const NTDLL    = 'ntdll.dll';
    public const GDI32    = 'gdi32.dll';

    private const HEAP_ZERO_MEMORY = 0x00000008;

    /** @var array<string, int> */
    private array $zendHandles = [];

    /** @var array<string, int> */
    private array $procCache = [];

    private int $hProcessHeap = 0;

    public function getDllHandle(string $dll): int
    {
        $key = strtolower($dll);
        if (isset($this->zendHandles[$key]) && $this->zendHandles[$key] !== 0) {
            return $this->zendHandles[$key];
        }

        $handle = (int)avis_load_dll($dll);
        if ($handle === 0) {
            throw new RuntimeException("Failed to load DLL via avis_load_dll(): {$dll}");
        }

        $this->zendHandles[$key] = $handle;
        return $handle;
    }

    /**
     * @param array<int, mixed> $args
     */
    public function callRaw(string $dll, string $fn, array $args = []): int
    {
        $handle = $this->getDllHandle($dll);
        return (int)avis_call_dll($handle, $fn, $args);
    }

    public function alloc(int $bytes): int
    {
        if ($this->hProcessHeap === 0) {
            $this->hProcessHeap = $this->callRaw(self::KERNEL32, 'GetProcessHeap', []);
        }
        $aligned = ($bytes + 7) & ~7;
        if ($aligned < 8) {
            $aligned = 8;
        }
        return $this->callRaw(self::KERNEL32, 'HeapAlloc', [$this->hProcessHeap, self::HEAP_ZERO_MEMORY, $aligned]);
    }

    public function freeMem(int $ptr): void
    {
        if ($ptr !== 0 && $this->hProcessHeap !== 0) {
            $this->callRaw(self::KERNEL32, 'HeapFree', [$this->hProcessHeap, 0, $ptr]);
        }
    }

    public function getProcAddr(string $dll, string $procName): int
    {
        $cacheKey = strtolower($dll) . '!' . $procName;
        if (isset($this->procCache[$cacheKey]) && $this->procCache[$cacheKey] !== 0) {
            return $this->procCache[$cacheKey];
        }

        $addr = $this->callRaw(self::AVIS_DLL, 'AvisDll_Resolve', [$dll, $procName]);
        if ($addr !== 0) {
            $this->procCache[$cacheKey] = $addr;
        }
        return $addr;
    }

    /**
     * @param array<int, int> $args
     */
    public function invokeProc(int $fnAddr, array $args = []): int
    {
        if ($fnAddr === 0) {
            return 0;
        }
        $argc = count($args);
        if ($argc === 0) {
            return $this->callRaw(self::AVIS_DLL, 'AvisDll_CallProc', [$fnAddr, 0, 0]);
        }

        $argvPtr = $this->alloc($argc * 8);
        for ($i = 0; $i < $argc; $i++) {
            $this->writeI64($argvPtr, $i * 8, $args[$i]);
        }

        $ret = $this->callRaw(self::AVIS_DLL, 'AvisDll_CallProc', [$fnAddr, $argc, $argvPtr]);
        $this->freeMem($argvPtr);
        return $ret;
    }

    /**
     * @param array<int, int> $args
     */
    public function invoke(string $dll, string $procName, array $args = []): int
    {
        $fnAddr = $this->getProcAddr($dll, $procName);
        return $this->invokeProc($fnAddr, $args);
    }

    public function utf8Alloc(string $text): int
    {
        $byteLen = strlen($text) + 1;
        $ptr = $this->alloc($byteLen);
        if ($ptr === 0) {
            return 0;
        }
        $padded = str_pad($text . "\0", ($byteLen + 3) & ~3, "\0");
        $len = strlen($padded);
        for ($i = 0; $i < $len; $i += 4) {
            $chunk = unpack('Vval', substr($padded, $i, 4));
            $this->writeI32($ptr, $i, (int)$chunk['val']);
        }
        return $ptr;
    }

    public function wideAlloc(string $text): int
    {
        $utf16 = mb_convert_encoding($text . "\0", 'UTF-16LE', 'UTF-8');
        $byteLen = strlen($utf16);
        $ptr = $this->alloc($byteLen);
        if ($ptr === 0) {
            return 0;
        }
        $padded = str_pad($utf16, ($byteLen + 3) & ~3, "\0");
        $len = strlen($padded);
        for ($i = 0; $i < $len; $i += 4) {
            $chunk = unpack('Vval', substr($padded, $i, 4));
            $this->writeI32($ptr, $i, (int)$chunk['val']);
        }
        return $ptr;
    }

    public function readI32(int $ptr, int $offset): int
    {
        return $this->callRaw(self::AVIS_DLL, 'AvisDll_ReadI32', [$ptr, $offset]);
    }

    public function readI64(int $ptr, int $offset): int
    {
        return $this->callRaw(self::AVIS_DLL, 'AvisDll_ReadI64', [$ptr, $offset]);
    }

    public function writeI32(int $ptr, int $offset, int $value): void
    {
        $this->callRaw(self::AVIS_DLL, 'AvisDll_WriteI32', [$ptr, $offset, $value]);
    }

    public function writeI64(int $ptr, int $offset, int $value): void
    {
        $this->callRaw(self::AVIS_DLL, 'AvisDll_WriteI64', [$ptr, $offset, $value]);
    }

    public function readCString(int $ptr, int $maxBytes = 512): string
    {
        if ($ptr === 0) {
            return '';
        }
        $chars = [];
        for ($off = 0; $off < $maxBytes; $off += 4) {
            $word = $this->readI32($ptr, $off);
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

    public function readWideString(int $wPtr, int $maxChars = 4096): string
    {
        if ($wPtr === 0) {
            return '';
        }
        $raw = '';
        $maxBytes = $maxChars * 2;
        for ($off = 0; $off < $maxBytes; $off += 4) {
            $word = $this->readI32($wPtr, $off);
            $lo = $word & 0xFFFF;
            $hi = ($word >> 16) & 0xFFFF;
            if ($lo === 0) {
                break;
            }
            $raw .= pack('v', $lo);
            if ($hi === 0) {
                break;
            }
            $raw .= pack('v', $hi);
        }
        if ($raw === '') {
            return '';
        }
        return (string)mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
    }

    public function setWindowText(int $hwnd, string $utf8Text): void
    {
        if ($hwnd === 0) {
            return;
        }
        $wPtr = $this->wideAlloc($utf8Text);
        if ($wPtr !== 0) {
            $this->invoke(self::USER32, 'SetWindowTextW', [$hwnd, $wPtr]);
            $this->freeMem($wPtr);
        }
    }

    public function getWindowText(int $hwnd, int $maxChars = 4096): string
    {
        if ($hwnd === 0) {
            return '';
        }
        $wBuf = $this->alloc($maxChars * 2);
        $this->invoke(self::USER32, 'GetWindowTextW', [$hwnd, $wBuf, $maxChars]);
        $text = $this->readWideString($wBuf, $maxChars);
        $this->freeMem($wBuf);
        return $text;
    }

    public function streamOutput(string $line): void
    {
        if (function_exists('avis_stream_write')) {
            avis_stream_write($line . "\n");
        }
    }
}
