<?php
declare(strict_types=1);

class CvbWin32HitRouter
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

    public const IDC_ARROW     = 32512;
    public const IDC_SIZENWSE  = 32642;
    public const IDC_SIZENESW  = 32643;
    public const IDC_SIZEWE    = 32644;
    public const IDC_SIZENS    = 32645;

    public const WM_NCLBUTTONUP = 0x00A2;
    public const WM_LBUTTONUP   = 0x0202;
    public const PM_REMOVE      = 0x0001;

    public static int $hoverMenuBar = 0;
    public static int $hoverFrame = 0;
    public static int $hoverActiveIdx = -1;
    public static int $hoverNextIdx = -1;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;

    public function __construct(CvbWin32Bridge $bridge, CvbWindowDragSizer $dragSizer)
    {
        $this->bridge    = $bridge;
        $this->dragSizer = $dragSizer;
    }

    public function detectFrameHitZone(int $hwnd, int $screenX, int $screenY, int $rectPtr): int
    {
        [$left, $top, $w, $h] = $this->dragSizer->readWindowRect($hwnd, $rectPtr);
        $right  = $left + $w;
        $bottom = $top + $h;
        $border = 10;

        $onLeft   = ($screenX >= $left && $screenX <= $left + $border);
        $onRight  = ($screenX <= $right && $screenX >= $right - $border);
        $onTop    = ($screenY >= $top && $screenY <= $top + $border);
        $onBottom = ($screenY <= $bottom && $screenY >= $bottom - $border);

        if ($onTop && $onLeft) {
            return self::HTTOPLEFT;
        }
        if ($onTop && $onRight) {
            return self::HTTOPRIGHT;
        }
        if ($onBottom && $onLeft) {
            return self::HTBOTTOMLEFT;
        }
        if ($onBottom && $onRight) {
            return self::HTBOTTOMRIGHT;
        }
        if ($onLeft) {
            return self::HTLEFT;
        }
        if ($onRight) {
            return self::HTRIGHT;
        }
        if ($onTop) {
            return self::HTTOP;
        }
        if ($onBottom) {
            return self::HTBOTTOM;
        }

        if ($screenY >= $top && $screenY <= $top + 32) {
            if ($screenX >= $right - 46) {
                return self::HTCLOSE;
            }
            if ($screenX >= $right - 92) {
                return self::HTMAXBUTTON;
            }
            if ($screenX >= $right - 138) {
                return self::HTMINBUTTON;
            }
            return self::HTCAPTION;
        }

        return 1;
    }

       public function openBarMenuAtCursor(object $form, int $hwndFrame, int $screenX, int $screenY, int $rectPtr): bool
    {
        $hMenuBar = (int) ($form->hMenuBar ?? 0);
        if ($hwndFrame === 0 || $hMenuBar === 0) {
            return false;
        }

        $count = $this->bridge->callWin32('user32.dll', 'GetMenuItemCount', array($hMenuBar));
        if ($count <= 0) {
            return false;
        }

        $hitInfo = $this->findMenuBarItemAtPoint($hwndFrame, $hMenuBar, $count, $screenX, $screenY, $rectPtr);
        if ($hitInfo === null) {
            return false;
        }

        $activeIdx = $hitInfo[0];

        // Read the '&' mnemonic character from the clicked top-level menu item (e.g. '&File' -> 'f')
        $strPtr = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(128));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($strPtr, 128));
        $len = (int) $this->bridge->callWin32('user32.dll', 'GetMenuStringA', array($hMenuBar, $activeIdx, $strPtr, 120, 0x0400));

        $text = '';
        for ($b = 0; $b < $len; $b += 4) {
            $word = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($strPtr, $b));
            for ($k = 0; $k < 4 && ($b + $k) < $len; $k++) {
                $ch = ($word >> ($k * 8)) & 0xFF;
                if ($ch === 0) {
                    break 2;
                }
                $text .= chr($ch);
            }
        }
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($strPtr));

        $ampPos   = strpos($text, '&');
        $mnemonic = ($ampPos !== false && isset($text[$ampPos + 1]))
            ? ord(strtolower($text[$ampPos + 1]))
            : ord(strtolower($text[0] ?? 'f'));

        // Focus frame and drain the mouse-up message so Windows doesn't immediately close the menu on click #1
        $this->bridge->callWin32('user32.dll', 'SetForegroundWindow', array($hwndFrame));
        $this->bridge->callWin32('user32.dll', 'SetActiveWindow', array($hwndFrame));

        while (($this->bridge->callWin32('user32.dll', 'GetAsyncKeyState', array(0x01)) & 0x8000) !== 0) {
            $this->bridge->callWin32('kernel32.dll', 'Sleep', array(4));
        }

        $drainMsgPtr = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(48));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($drainMsgPtr, 48));
        while ($this->bridge->callWin32('user32.dll', 'PeekMessageA', array($drainMsgPtr, 0, self::WM_NCLBUTTONUP, self::WM_NCLBUTTONUP, self::PM_REMOVE)) !== 0) {
        }
        while ($this->bridge->callWin32('user32.dll', 'PeekMessageA', array($drainMsgPtr, 0, self::WM_LBUTTONUP, self::WM_LBUTTONUP, self::PM_REMOVE)) !== 0) {
        }
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($drainMsgPtr));

        // Enter Windows' native horizontal menu-bar tracking loop via DefWindowProcA(WM_SYSCOMMAND, SC_KEYMENU, mnemonic)
        // Opens on 1 click AND automatically switches dropdowns as you hover across the menu bar!
        $this->bridge->callWin32('user32.dll', 'DefWindowProcA', array($hwndFrame, 0x0112, 0xF100, $mnemonic));
        return true;
    }


    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    public function findMenuBarItemAtPoint(int $hwndFrame, int $hMenuBar, int $count, int $screenX, int $screenY, int $rectPtr): ?array
    {
        for ($i = 0; $i < $count; $i++) {
            $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($rectPtr, 16));
            if ($this->bridge->callWin32('user32.dll', 'GetMenuItemRect', array($hwndFrame, $hMenuBar, $i, $rectPtr)) === 0) {
                continue;
            }

            $left   = $this->dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 0)));
            $top    = $this->dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 4)));
            $right  = $this->dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8)));
            $bottom = $this->dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12)));

            if ($screenX >= $left && $screenX <= $right && $screenY >= $top && $screenY <= $bottom) {
                return array($i, $left, $bottom);
            }
        }

        return null;
    }

    public function applyResizeCursorForHit(int $hit): bool
    {
        $cursorId = match ($hit) {
            self::HTTOPLEFT, self::HTBOTTOMRIGHT => self::IDC_SIZENWSE,
            self::HTTOPRIGHT, self::HTBOTTOMLEFT => self::IDC_SIZENESW,
            self::HTLEFT, self::HTRIGHT          => self::IDC_SIZEWE,
            self::HTTOP, self::HTBOTTOM          => self::IDC_SIZENS,
            default                              => 0,
        };

        if ($cursorId === 0) {
            return false;
        }

        $hCursor = $this->bridge->callWin32('user32.dll', 'LoadCursorA', array(0, $cursorId));
        if ($hCursor !== 0) {
            $this->bridge->callWin32('user32.dll', 'SetCursor', array($hCursor));
        }

        return true;
    }

    public function syncMdiClientToFrame(int $hwndFrame, int $hwndClient, int $rectPtr, ?object $form = null): void
    {
        if ($hwndFrame === 0 || $hwndClient === 0) {
            return;
        }

        $frameStyle = $this->bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndFrame, -16));
        if (($frameStyle & 0x02000000) === 0) {
            $this->bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndFrame, -16, $frameStyle | 0x02000000));
        }

        $clientStyle = $this->bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndClient, -16));
        if (($clientStyle & 0x06000000) !== 0x06000000) {
            $this->bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndClient, -16, $clientStyle | 0x06000000));
        }

        [$cw, $ch] = $this->dragSizer->readClientSize($hwndFrame, $rectPtr);
        $sbRightW  = 0;
if ($form !== null && isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
$form->tabSidebar->layout($cw, $ch);
$sbRightW = ($form->tabSidebar->activeMask !== 0)
? (int) ($form->tabSidebar->sidebarWidth ?? 290)
: 0;
}
$this->bridge->callWin32('user32.dll', 'MoveWindow', array($hwndClient, 0, 0, max(200, $cw - $sbRightW), $ch, 1));
$this->bridge->callWin32('user32.dll', 'InvalidateRect', array($hwndClient, 0, 1));
}
public function requestFormClose(object $form, int $targetHwnd, int $unloadMode): bool
{
$cancel = 0;
$qFn    = $form->name . '_QueryUnload';
if (function_exists($qFn)) {
$qFn($form->DLL, $form, $cancel, $unloadMode);
}
if ($cancel !== 0) {
return false;
}
$uFn = $form->name . '_Unload';
if (function_exists($uFn)) {
$uFn($form->DLL, $form, $cancel);
}
if ($cancel !== 0) {
return false;
}
$this->bridge->callWin32('user32.dll', 'DestroyWindow', array($targetHwnd));
return true;
}
public function dispatchCommandId(object $form, int $cmdId): void
{
if ($cmdId <= 0) {
return;
}
foreach ($form->procTable as $slot) {
$slotProcId = (int) ($slot['proc_id'] ?? 0);
$slotCmdId  = (int) ($slot['cmd_id'] ?? 0);
if ($cmdId === $slotProcId || ($slotCmdId > 0 && $cmdId === $slotCmdId)) {
$target = (string) ($slot['target'] ?? '');
if ($target !== '') {
$this->dragSizer->fireEvent($target, 'Click', $form, array());
return;
}
}
}
$suffix  = '_' . $cmdId . '_click';
$userFns = get_defined_functions()['user'] ?? array();
foreach ($userFns as $fnName) {
if (str_starts_with($fnName, 'mnu') && str_ends_with($fnName, $suffix)) {
$fnName($form->DLL, $form);
return;
}
}
}
}