<?php
declare(strict_types=1);

class CvbWebBrowserHitTest
{
    public const HTCAPTION     = 2;
    public const HTMINBUTTON   = 8;
    public const HTMAXBUTTON   = 9;
    public const HTLEFT        = 10;
    public const HTRIGHT       = 11;
    public const HTTOP         = 12;
    public const HTTOPLEFT     = 13;
    public const HTTOPRIGHT    = 14;
    public const HTBOTTOM      = 15;
    public const HTBOTTOMLEFT  = 16;
    public const HTBOTTOMRIGHT = 17;
    public const HTCLOSE       = 20;

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public static function getChildRelativeBounds(object $bridge, int $hwndChild, int $hwndParent): array
    {
        $ptPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));
        $rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));

        $bridge->callWin32('user32.dll', 'GetWindowRect', array($hwndChild, $rectPtr));
        $wLeft = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 0));
        $wTop  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 4));
        $wW    = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8)) - $wLeft;
        $wH    = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12)) - $wTop;

        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ptPtr, 0, $wLeft));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ptPtr, 4, $wTop));
        $bridge->callWin32('user32.dll', 'ScreenToClient', array($hwndParent, $ptPtr));
        $relX = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 0));
        $relY = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 4));

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));

        return array($relX, $relY, $wW, $wH);
    }

    public static function hitTestChildChrome(object $bridge, int $hwndChild): int
    {
        $ptPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));
        $rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));

        $bridge->callWin32('user32.dll', 'GetCursorPos', array($ptPtr));
        $sx = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 0));
        $sy = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 4));

        $bridge->callWin32('user32.dll', 'GetWindowRect', array($hwndChild, $rectPtr));
        $left   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 0));
        $top    = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 4));
        $right  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8));
        $bottom = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12));

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));

        if ($sx < $left || $sx > $right || $sy < $top || $sy > $bottom) {
            return 0;
        }

        // Never intercept clicks landing on toolbar buttons or comboboxes inside the client area
        $packedPt = ($sx & 0xFFFF) | (($sy & 0xFFFF) << 16);
        $hAtPt    = (int) $bridge->callWin32('user32.dll', 'WindowFromPoint', array($packedPt));
        if ($hAtPt !== 0 && $hAtPt !== $hwndChild) {
            return 1;
        }

        $border = 7;
        $onL    = ($sx <= $left + $border);
        $onR    = ($sx >= $right - $border);
        $onT    = ($sy <= $top + $border);
        $onB    = ($sy >= $bottom - $border);

        if ($onT && $onL) {
            return self::HTTOPLEFT;
        }
        if ($onT && $onR) {
            return self::HTTOPRIGHT;
        }
        if ($onB && $onL) {
            return self::HTBOTTOMLEFT;
        }
        if ($onB && $onR) {
            return self::HTBOTTOMRIGHT;
        }
        if ($onL) {
            return self::HTLEFT;
        }
        if ($onR) {
            return self::HTRIGHT;
        }
        if ($onT) {
            return self::HTTOP;
        }
        if ($onB) {
            return self::HTBOTTOM;
        }

        // Strict title-bar height (top + 25px) so it never overlaps toolbar controls
        if ($sy <= $top + 25) {
            if ($sx >= $right - 34) {
                return self::HTCLOSE;
            }
            if ($sx >= $right - 66) {
                return self::HTMAXBUTTON;
            }
            if ($sx >= $right - 98) {
                return self::HTMINBUTTON;
            }
            return self::HTCAPTION;
        }

        return 1;
    }
}
