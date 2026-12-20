<?php
declare(strict_types=1);

class CvbWindowDragSizer
{
    public const HTCAPTION     = 2;
    public const HTLEFT        = 10;
    public const HTRIGHT       = 11;
    public const HTTOP         = 12;
    public const HTTOPLEFT     = 13;
    public const HTTOPRIGHT    = 14;
    public const HTBOTTOM      = 15;
    public const HTBOTTOMLEFT  = 16;
    public const HTBOTTOMRIGHT = 17;

    private CvbWin32Bridge $bridge;

    public int $lastLeft    = 0;
    public int $lastTop     = 0;
    public int $lastOuterW  = 0;
    public int $lastOuterH  = 0;
    public int $lastClientW = 0;
    public int $lastClientH = 0;

    public function __construct(CvbWin32Bridge $bridge)
    {
        $this->bridge = $bridge;
        $this->bridge->callWin32('user32.dll', 'SetProcessDPIAware', []);
    }

    public function toSigned32(int $val): int
    {
        $masked = $val & 0xFFFFFFFF;
        return ($masked & 0x80000000) !== 0 ? ($masked - 0x100000000) : $masked;
    }

    public function captureInitialBounds(int $hwnd, int $rectPtr): void
    {
        [$this->lastLeft, $this->lastTop, $this->lastOuterW, $this->lastOuterH] = $this->readWindowRect($hwnd, $rectPtr);
        [$this->lastClientW, $this->lastClientH]                                = $this->readClientSize($hwnd, $rectPtr);
    }

    /**
     * Converts a screen-space rect into parent-client coordinates when $targetHwnd is a child window.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public function readLocalWindowRect(int $targetHwnd, int $rectPtr, int $ptPtr): array
    {
        [$scrLeft, $scrTop, $w, $h] = $this->readWindowRect($targetHwnd, $rectPtr);
        $parentHwnd                 = $this->bridge->callWin32('user32.dll', 'GetParent', [$targetHwnd]);

        if ($parentHwnd !== 0) {
            $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptPtr, 0, $scrLeft]);
            $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptPtr, 4, $scrTop]);
            $this->bridge->callWin32('user32.dll', 'ScreenToClient', [$parentHwnd, $ptPtr]);
            $locLeft = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$ptPtr, 0]));
            $locTop  = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$ptPtr, 4]));
            return [$locLeft, $locTop, $w, $h];
        }

        return [$scrLeft, $scrTop, $w, $h];
    }

    /**
     * Locks the window directly under the pointer using parent-local origin + screen-delta vectors.
     */
    public function dragOrSizeWindow(
        object $form,
        int $targetHwnd,
        int $hitTest,
        int $rectPtr,
        int $ptPtr,
        int $msgPtr,
        string $eventPrefix,
        int $minW = 180,
        int $minH = 120,
        ?callable $onBoundsChanged = null
    ): void {
        $this->bridge->callWin32('user32.dll', 'SetCapture', [$targetHwnd]);

        [$startCursorX, $startCursorY]        = $this->readCursorPos($ptPtr);
        [$origLeft, $origTop, $origW, $origH] = $this->readLocalWindowRect($targetHwnd, $rectPtr, $ptPtr);

        $origRight  = $origLeft + $origW;
        $origBottom = $origTop + $origH;
        $isMove     = ($hitTest === self::HTCAPTION);

        $curLeft = $origLeft;
        $curTop  = $origTop;
        $curW    = $origW;
        $curH    = $origH;

        $this->fireEvent($eventPrefix, 'DragStart', $form, [$isMove ? 'move' : 'size', $origLeft, $origTop, $origW, $origH]);

        while (($this->bridge->callWin32('user32.dll', 'GetAsyncKeyState', [0x01]) & 0x8000) !== 0) {
            while ($this->bridge->callWin32('user32.dll', 'PeekMessageA', [$msgPtr, 0, 0, 0, 1]) !== 0) {
                $this->bridge->callWin32('user32.dll', 'TranslateMessage', [$msgPtr]);
                $this->bridge->callWin32('user32.dll', 'DispatchMessageA', [$msgPtr]);
            }

            [$curX, $curY] = $this->readCursorPos($ptPtr);
            $dx            = $curX - $startCursorX;
            $dy            = $curY - $startCursorY;

            $newLeft = $origLeft;
            $newTop  = $origTop;
            $newW    = $origW;
            $newH    = $origH;

            if ($isMove) {
                $newLeft = $origLeft + $dx;
                $newTop  = $origTop + $dy;
            } else {
                if (in_array($hitTest, [self::HTRIGHT, self::HTTOPRIGHT, self::HTBOTTOMRIGHT], true)) {
                    $newW = max($minW, $origW + $dx);
                }
                if (in_array($hitTest, [self::HTLEFT, self::HTTOPLEFT, self::HTBOTTOMLEFT], true)) {
                    $newW    = max($minW, $origW - $dx);
                    $newLeft = $origRight - $newW;
                }
                if (in_array($hitTest, [self::HTBOTTOM, self::HTBOTTOMLEFT, self::HTBOTTOMRIGHT], true)) {
                    $newH = max($minH, $origH + $dy);
                }
                if (in_array($hitTest, [self::HTTOP, self::HTTOPLEFT, self::HTTOPRIGHT], true)) {
                    $newH   = max($minH, $origH - $dy);
                    $newTop = $origBottom - $newH;
                }
            }

            if ($newLeft !== $curLeft || $newTop !== $curTop || $newW !== $curW || $newH !== $curH) {
                $curLeft = $newLeft;
                $curTop  = $newTop;
                $curW    = $newW;
                $curH    = $newH;

                $this->bridge->callWin32('user32.dll', 'SetWindowPos', [$targetHwnd, 0, $curLeft, $curTop, $curW, $curH, 0x0014]);

                if ($isMove) {
                    $this->fireEvent($eventPrefix, 'Moving', $form, [$curLeft, $curTop]);
                } else {
                    $this->fireEvent($eventPrefix, 'Sizing', $form, [$curW, $curH]);
                }

                if ($onBoundsChanged !== null) {
                    $onBoundsChanged($curLeft, $curTop, $curW, $curH, $isMove);
                }
            }

            $this->bridge->callWin32('kernel32.dll', 'Sleep', [4]);
        }

        $this->bridge->callWin32('user32.dll', 'ReleaseCapture', []);
        $this->fireEvent($eventPrefix, 'DragEnd', $form, [$curLeft, $curTop, $curW, $curH]);
    }

    public function syncAndEmitBounds(object $form, int $rectPtr): void
    {
        [$left, $top, $outerW, $outerH] = $this->readWindowRect($form->hwnd, $rectPtr);
        [$clientW, $clientH]            = $this->readClientSize($form->hwnd, $rectPtr);

        if ($left !== $this->lastLeft || $top !== $this->lastTop) {
            $this->lastLeft           = $left;
            $this->lastTop            = $top;
            $form->properties['Left'] = $left;
            $form->properties['Top']  = $top;
            $this->fireEvent($form->name, 'Move', $form, [$left, $top]);
        }

        if ($outerW !== $this->lastOuterW || $outerH !== $this->lastOuterH || $clientW !== $this->lastClientW || $clientH !== $this->lastClientH) {
            $this->lastOuterW                 = $outerW;
            $this->lastOuterH                 = $outerH;
            $this->lastClientW                = $clientW;
            $this->lastClientH                = $clientH;
            $form->properties['ClientWidth']  = $clientW;
            $form->properties['ClientHeight'] = $clientH;
            $this->fireEvent($form->name, 'Resize', $form, [$clientW, $clientH]);
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public function readWindowRect(int $hwnd, int $rectPtr): array
    {
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$rectPtr, 16]);
        $this->bridge->callWin32('user32.dll', 'GetWindowRect', [$hwnd, $rectPtr]);
        $left   = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 0]));
        $top    = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 4]));
        $right  = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 8]));
        $bottom = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 12]));
        return [$left, $top, $right - $left, $bottom - $top];
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function readClientSize(int $hwnd, int $rectPtr): array
    {
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$rectPtr, 16]);
        $this->bridge->callWin32('user32.dll', 'GetClientRect', [$hwnd, $rectPtr]);
        $w = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 8]));
        $h = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 12]));
        return [$w, $h];
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function readCursorPos(int $ptPtr): array
    {
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$ptPtr, 8]);
        $this->bridge->callWin32('user32.dll', 'GetCursorPos', [$ptPtr]);
        $x = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$ptPtr, 0]));
        $y = $this->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$ptPtr, 4]));
        return [$x, $y];
    }

    /**
     * @param array<int, mixed> $args
     */
    public function fireEvent(string $objectName, string $eventName, object $form, array $args): void
    {
        $router = $objectName . '_OnEvent';
        if (function_exists($router)) {
            $router($form->DLL, $form, $eventName, $args);
            return;
        }

        $directFn = $objectName . '_' . $eventName;
        if (function_exists($directFn)) {
            $directFn($form->DLL, $form, ...$args);
        }
    }
}
