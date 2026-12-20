<?php
declare(strict_types=1);

class CvbWin32Native
{
    public const WM_SYSCOMMAND  = 0x0112;
    public const SC_MINIMIZE    = 0xF020;
    public const SC_MAXIMIZE    = 0xF030;
    public const SC_RESTORE     = 0xF120;
    public const WM_MDIRESTORE  = 0x0223;
    public const WM_MDIMAXIMIZE = 0x0225;

    private string $redistDllDir;

    /** @var array<string, mixed> */
    public array $dllHandles = [];

    public function __construct(string $v14Root)
    {
        $this->redistDllDir = $v14Root
            . DIRECTORY_SEPARATOR . 'ext'
            . DIRECTORY_SEPARATOR . 'redist'
            . DIRECTORY_SEPARATOR . 'dll';
    }

    public function callRedist(string $dllFileName, string $symbol, array $args = []): mixed
    {
        if (!isset($this->dllHandles[$dllFileName])) {
            $fullDll = $this->redistDllDir . DIRECTORY_SEPARATOR . $dllFileName;
            $this->dllHandles[$dllFileName] = avis_load_dll($fullDll);
        }

        return avis_call_dll($this->dllHandles[$dllFileName], $symbol, ...$args);
    }

    /**
     * @param array<int, int|string> $args
     */
    public function callWin32(string $winDll, string $procName, array $args = []): int
    {
        $this->callRedist('avis_dll.dll', 'AvisDll_LoadA', [$winDll]);

        $argc     = count($args);
        $tempPtrs = [];
        $argvPtr  = 0;

        if ($argc > 0) {
            $argvPtr = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Alloc', [$argc * 8]);
            foreach ($args as $idx => $val) {
                if (is_string($val)) {
                    $strPtr     = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', [$val]);
                    $tempPtrs[] = $strPtr;
                    $slotVal    = $strPtr;
                } else {
                    $slotVal = (int) $val;
                }
                $this->callRedist('avis_dll.dll', 'AvisDll_WriteI64', [$argvPtr, $idx * 8, $slotVal]);
            }
        }

        $result = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Call', [$winDll, $procName, $argc, $argvPtr]);

        foreach ($tempPtrs as $p) {
            if ($p !== 0) {
                $this->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$p]);
            }
        }
        if ($argvPtr !== 0) {
            $this->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$argvPtr]);
        }

        return $result;
    }

    /**
     * Puts a top-level Win32 frame into true OS WS_MAXIMIZE / WS_MINIMIZE / Normal state
     * via DefWindowProcA(WM_SYSCOMMAND, SC_MAXIMIZE / SC_RESTORE / SC_MINIMIZE).
     */
    public function setFrameWindowState(int $hwndFrame, int $targetState): void
    {
        if ($hwndFrame === 0) {
            return;
        }

        if ($targetState === 2) {
            $this->callWin32('user32.dll', 'DefWindowProcA', [$hwndFrame, self::WM_SYSCOMMAND, self::SC_MAXIMIZE, 0]);
        } elseif ($targetState === 1) {
            $this->callWin32('user32.dll', 'DefWindowProcA', [$hwndFrame, self::WM_SYSCOMMAND, self::SC_MINIMIZE, 0]);
        } else {
            $this->callWin32('user32.dll', 'DefWindowProcA', [$hwndFrame, self::WM_SYSCOMMAND, self::SC_RESTORE, 0]);
        }
    }

    /**
     * Toggles true OS maximize/restore state on the top-level MDI Frame.
     */
    public function toggleFrameMaximize(int $hwndFrame): void
    {
        $isZoomed = $this->callWin32('user32.dll', 'IsZoomed', [$hwndFrame]);
        $this->setFrameWindowState($hwndFrame, $isZoomed !== 0 ? 0 : 2);
    }

    /**
     * Puts an MDI Child document into true Win32 MDI maximized/restored state via MDICLIENT.
     */
    public function setMdiChildState(int $hwndMdiClient, int $hwndChild, int $targetState): void
    {
        if ($hwndChild === 0) {
            return;
        }

        if ($targetState === 2 && $hwndMdiClient !== 0) {
            $this->callWin32('user32.dll', 'SendMessageA', [$hwndMdiClient, self::WM_MDIMAXIMIZE, $hwndChild, 0]);
        } elseif ($targetState === 1) {
            $this->callWin32('user32.dll', 'DefWindowProcA', [$hwndChild, self::WM_SYSCOMMAND, self::SC_MINIMIZE, 0]);
        } elseif ($hwndMdiClient !== 0) {
            $this->callWin32('user32.dll', 'SendMessageA', [$hwndMdiClient, self::WM_MDIRESTORE, $hwndChild, 0]);
        } else {
            $this->callWin32('user32.dll', 'DefWindowProcA', [$hwndChild, self::WM_SYSCOMMAND, self::SC_RESTORE, 0]);
        }
    }

    /**
     * Toggles true MDI maximize/restore state on an MDI Child document.
     */
    public function toggleMdiChildMaximize(int $hwndMdiClient, int $hwndChild): void
    {
        $isZoomed = $this->callWin32('user32.dll', 'IsZoomed', [$hwndChild]);
        $this->setMdiChildState($hwndMdiClient, $hwndChild, $isZoomed !== 0 ? 0 : 2);
    }
}
