<?php
declare(strict_types=1);

class CvbWin32InputRouter
{
    public const WM_ACTIVATE      = 0x0006;
    public const WM_SETFOCUS      = 0x0007;
    public const WM_KILLFOCUS     = 0x0008;
    public const WM_CONTEXTMENU   = 0x007B;
    public const WM_KEYDOWN       = 0x0100;
    public const WM_KEYUP         = 0x0101;
    public const WM_CHAR          = 0x0102;
    public const WM_MOUSEMOVE     = 0x0200;
    public const WM_LBUTTONDOWN   = 0x0201;
    public const WM_LBUTTONUP     = 0x0202;
    public const WM_LBUTTONDBLCLK = 0x0203;
    public const WM_RBUTTONDOWN   = 0x0204;
    public const WM_RBUTTONUP     = 0x0205;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;

    public function __construct(CvbWin32Bridge $bridge, CvbWindowDragSizer $dragSizer)
    {
        $this->bridge    = $bridge;
        $this->dragSizer = $dragSizer;
    }

    /**
     * @param array<int, string> $hwndToControl
     */
    public function handleControlAndClientEvents(
        object $form,
        array $hwndToControl,
        int $msgHwnd,
        int $uMsg,
        int $wParam,
        int $lParam,
        int $ptX,
        int $ptY,
        int $rectPtr,
        int $ptPtr
    ): void {
        if (isset($form->runtimeChildCtrls[$msgHwnd], $form->runtimeChildForms[$msgHwnd])) {
            $runForm = $form->runtimeChildForms[$msgHwnd];
            $runCtrl = $form->runtimeChildCtrls[$msgHwnd];
            $wClass  = (string) ($runForm->controls[$runCtrl]['win_class'] ?? 'STATIC');

            if ($uMsg === self::WM_LBUTTONUP) {
                foreach ($runForm->controls as $cKey => $cInfo) {
                    if (($cInfo['win_class'] ?? '') === 'EDIT') {
                        $this->bridge->syncControlTextFromWin32($runForm, $cKey);
                    }
                }
                $this->dragSizer->fireEvent($runCtrl, 'Click', $runForm, array());
                $runForm->saveCookie();
            } elseif ($uMsg === self::WM_CHAR && $wClass === 'EDIT') {
                $this->bridge->syncControlTextFromWin32($runForm, $runCtrl);
                $this->dragSizer->fireEvent($runCtrl, 'Change', $runForm, array());
            }
            return;
        }

        if (isset($hwndToControl[$msgHwnd])) {
            $ctrlName = $hwndToControl[$msgHwnd];
            $winClass = (string) ($form->controls[$ctrlName]['win_class'] ?? 'STATIC');

            if ($uMsg === self::WM_LBUTTONUP) {
                foreach ($form->controls as $cKey => $cInfo) {
                    if (($cInfo['win_class'] ?? '') === 'EDIT') {
                        $this->bridge->syncControlTextFromWin32($form, $cKey);
                    }
                }
                $this->dragSizer->fireEvent($ctrlName, 'Click', $form, array());
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
            } elseif ($uMsg === self::WM_CHAR && $winClass === 'EDIT') {
                $this->bridge->syncControlTextFromWin32($form, $ctrlName);
                $this->dragSizer->fireEvent($ctrlName, 'KeyPress', $form, array($wParam & 0xFFFF));
                $this->dragSizer->fireEvent($ctrlName, 'Change', $form, array());
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
            } elseif ($uMsg === self::WM_SETFOCUS) {
                $this->dragSizer->fireEvent($ctrlName, 'GotFocus', $form, array());
            } elseif ($uMsg === self::WM_KILLFOCUS) {
                $this->dragSizer->fireEvent($ctrlName, 'LostFocus', $form, array());
            }
            return;
        }

        if ($msgHwnd === $form->hwnd) {
            $cx = $this->dragSizer->toSigned32($lParam & 0xFFFF);
            $cy = $this->dragSizer->toSigned32(($lParam >> 16) & 0xFFFF);

            if ($uMsg === self::WM_ACTIVATE) {
                $activeState = $wParam & 0xFFFF;
                $this->dragSizer->fireEvent($form->name, $activeState !== 0 ? 'Activate' : 'Deactivate', $form, array());
            } elseif ($uMsg === self::WM_SETFOCUS) {
                $this->dragSizer->fireEvent($form->name, 'GotFocus', $form, array());
            } elseif ($uMsg === self::WM_KILLFOCUS) {
                $this->dragSizer->fireEvent($form->name, 'LostFocus', $form, array());
            } elseif ($uMsg === self::WM_MOUSEMOVE) {
                $this->dragSizer->fireEvent($form->name, 'MouseMove', $form, array($wParam & 0xFFFF, 0, $cx, $cy));
            } elseif ($uMsg === self::WM_LBUTTONDOWN) {
                $this->dragSizer->fireEvent($form->name, 'MouseDown', $form, array(1, 0, $cx, $cy));
            } elseif ($uMsg === self::WM_LBUTTONUP) {
                $this->dragSizer->fireEvent($form->name, 'MouseUp', $form, array(1, 0, $cx, $cy));
                $this->dragSizer->fireEvent($form->name, 'Click', $form, array());
            } elseif ($uMsg === self::WM_LBUTTONDBLCLK) {
                $this->dragSizer->fireEvent($form->name, 'DblClick', $form, array());
            } elseif ($uMsg === self::WM_RBUTTONDOWN) {
                $this->dragSizer->fireEvent($form->name, 'MouseDown', $form, array(2, 0, $cx, $cy));
            } elseif ($uMsg === self::WM_RBUTTONUP) {
                $this->dragSizer->fireEvent($form->name, 'MouseUp', $form, array(2, 0, $cx, $cy));
                $this->dragSizer->fireEvent($form->name, 'ContextMenu', $form, array($ptX, $ptY));
            } elseif ($uMsg === self::WM_CONTEXTMENU) {
                $this->dragSizer->fireEvent($form->name, 'ContextMenu', $form, array($ptX, $ptY));
            } elseif ($uMsg === self::WM_KEYDOWN) {
                $this->dragSizer->fireEvent($form->name, 'KeyDown', $form, array($wParam & 0xFFFF, 0));
            } elseif ($uMsg === self::WM_KEYUP) {
                $this->dragSizer->fireEvent($form->name, 'KeyUp', $form, array($wParam & 0xFFFF, 0));
            } elseif ($uMsg === self::WM_CHAR) {
                $this->dragSizer->fireEvent($form->name, 'KeyPress', $form, array($wParam & 0xFFFF));
            }
        }
    }
}
