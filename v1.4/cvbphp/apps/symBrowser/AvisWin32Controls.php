<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — Native Wrapper around avis_winctrl.h (Zero Argument Limits)
 * Location: programs\examples\symBrowser\AvisWin32Controls.php
 */
final class AvisWin32Controls
{
    private const DLL_NAME = 'avis_winctrl.dll';

    public static function init(): bool
    {
        AvisDll::init();
        $hDll = AvisRuntime::loadDll(self::DLL_NAME);
        if ($hDll === 0) {
            return false;
        }
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_Init') !== 0;
    }

    /**
     * AvisWinCtrl_CreateWindowA(hParent, ctrlId, utf8Title, x, y, w, h, style, exStyle)
     */
    public static function createWindow(
        int $hParent,
        int $ctrlId,
        string $utf8Title,
        int $x,
        int $y,
        int $w,
        int $h,
        int $style = 0x10CF0000, // WS_OVERLAPPEDWINDOW | WS_VISIBLE
        int $exStyle = 0
    ): int {
        return AvisDll::invokeExport(
            self::DLL_NAME,
            'AvisWinCtrl_CreateWindowA',
            $hParent,
            $ctrlId,
            $utf8Title,
            $x,
            $y,
            $w,
            $h,
            $style,
            $exStyle
        );
    }

    /**
     * AvisWinCtrl_CreateControlA(hParent, utf8Type, ctrlId, utf8Text, x, y, w, h, extraStyle)
     */
    public static function createControl(
        int $hParent,
        string $utf8Type,
        int $ctrlId,
        string $utf8Text,
        int $x,
        int $y,
        int $w,
        int $h,
        int $extraStyle = 0
    ): int {
        return AvisDll::invokeExport(
            self::DLL_NAME,
            'AvisWinCtrl_CreateControlA',
            $hParent,
            $utf8Type,
            $ctrlId,
            $utf8Text,
            $x,
            $y,
            $w,
            $h,
            $extraStyle
        );
    }

    public static function destroy(int $hWnd): bool
    {
        return $hWnd !== 0 && (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_Destroy', $hWnd) !== 0;
    }

    public static function show(int $hWnd, int $showCmd = 5): bool
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_Show', $hWnd, $showCmd) !== 0;
    }

    public static function setText(int $hWnd, string $utf8Text): bool
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_SetTextA', $hWnd, $utf8Text) !== 0;
    }

    public static function getText(int $hWnd, int $maxBytes = 4096): string
    {
        $buf = AvisDll::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }

        try {
            $len = (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_GetTextA', $hWnd, $buf, $maxBytes);
            if ($len <= 0) {
                return '';
            }
            $chars = [];
            for ($i = 0; $i < $maxBytes; $i++) {
                $b = AvisDll::readI32($buf, $i) & 0xFF;
                if ($b === 0) {
                    break;
                }
                $chars[] = chr($b);
            }
            return implode('', $chars);
        } finally {
            AvisDll::freeMem($buf);
        }
    }

    public static function addItem(int $hCtrl, string $utf8Item): int
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_AddItemA', $hCtrl, $utf8Item);
    }

    public static function clearItems(int $hCtrl): void
    {
        AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_ClearItems', $hCtrl);
    }

    public static function getSelIndex(int $hCtrl): int
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_GetSelIndex', $hCtrl);
    }

    public static function setSelIndex(int $hCtrl, int $index): int
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_SetSelIndex', $hCtrl, $index);
    }

    public static function pumpMessages(int $hMdiClient = 0, int $maxMessages = 64): int
    {
        return (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_PumpMessages', $hMdiClient, $maxMessages);
    }

    /**
     * Pops the next queued WM_COMMAND event from avis_winctrl's command queue.
     *
     * @return array{ctrlId: int, notifyCode: int}|null
     */
    public static function popLastCommand(int $hWnd): ?array
    {
        $outPtr = AvisDll::alloc(8);
        if ($outPtr === 0) {
            return null;
        }

        try {
            $hasCmd = (int) AvisRuntime::callDll(self::DLL_NAME, 'AvisWinCtrl_PopLastCommand', $hWnd, $outPtr, $outPtr + 4);
            if ($hasCmd === 0) {
                return null;
            }
            return [
                'ctrlId'     => AvisDll::readI32($outPtr, 0),
                'notifyCode' => AvisDll::readI32($outPtr, 4),
            ];
        } finally {
            AvisDll::freeMem($outPtr);
        }
    }
}
