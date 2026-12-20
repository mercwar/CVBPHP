<?php
declare(strict_types=1);

class CvbWin32FrameHandler
{
    public const WM_SETCURSOR       = 0x0020;
    public const WM_NCMOUSEMOVE     = 0x00A0;
    public const WM_NCLBUTTONDOWN   = 0x00A1;
    public const WM_NCLBUTTONDBLCLK = 0x00A3;
    public const WM_SYSCOMMAND      = 0x0112;
    public const WM_MOUSEMOVE       = 0x0200;
    public const WM_LBUTTONDOWN     = 0x0201;
    public const WM_LBUTTONUP       = 0x0202;

    public const HTMENU             = 5;

    public const SC_SIZE            = 0xF000;
    public const SC_MOVE            = 0xF010;
    public const SC_MINIMIZE        = 0xF020;
    public const SC_MAXIMIZE        = 0xF030;
    public const SC_CLOSE           = 0xF060;
    public const SC_MOUSEMENU       = 0xF090;
    public const SC_KEYMENU         = 0xF100;
    public const SC_RESTORE         = 0xF120;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;
    private CvbWin32HitRouter $hitRouter;

    public function __construct(
        CvbWin32Bridge $bridge,
        CvbWindowDragSizer $dragSizer,
        CvbWin32HitRouter $hitRouter
    ) {
        $this->bridge    = $bridge;
        $this->dragSizer = $dragSizer;
        $this->hitRouter = $hitRouter;
    }

    public function handleFrameOrChildChrome(
        object $form,
        int $hwndFrame,
        int $hwndClient,
        int $msgHwnd,
        int $uMsg,
        int $wParam,
        int $ptX,
        int $ptY,
        int $msgPtr,
        int $rectPtr,
        int $ptPtr
    ): ?bool {
        // 0. Check top-level Menu Bar clicks via GetMenuItemRect -> DefWindowProcA(SC_MOUSEMENU)
        if ($msgHwnd === $hwndFrame && ($uMsg === self::WM_NCLBUTTONDOWN || $uMsg === self::WM_LBUTTONDOWN)) {
            if ($this->hitRouter->openBarMenuAtCursor($form, $hwndFrame, $ptX, $ptY, $rectPtr)) {
                return true;
            }
        }

        // 1. Hover Resize Cursor Feedback on Outer MDI Frame & Inner MDI Child Borders
        if (($msgHwnd === $hwndFrame || $msgHwnd === $form->hwnd) && in_array($uMsg, [self::WM_NCMOUSEMOVE, self::WM_MOUSEMOVE, self::WM_SETCURSOR], true)) {
            if ($this->bridge->callWin32('user32.dll', 'IsZoomed', [$msgHwnd]) === 0) {
                $hoverHit = $this->hitRouter->detectFrameHitZone($msgHwnd, $ptX, $ptY, $rectPtr);
                if ($this->hitRouter->applyResizeCursorForHit($hoverHit)) {
                    return true;
                }
            }
        }

        // 2. Outer MDI Container Frame Title-Bar & 8-Way Border Drag/Resize
        if ($msgHwnd === $hwndFrame && ($uMsg === self::WM_NCLBUTTONDOWN || $uMsg === self::WM_LBUTTONDOWN)) {
            $hit = ($uMsg === self::WM_NCLBUTTONDOWN)
                ? ($wParam & 0xFFFF)
                : $this->hitRouter->detectFrameHitZone($hwndFrame, $ptX, $ptY, $rectPtr);

            if ($hit === CvbWin32HitRouter::HTCLOSE) {
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return !$this->hitRouter->requestFormClose($form, $hwndFrame, 0);
            }
            if ($hit === CvbWin32HitRouter::HTMINBUTTON) {
                $this->bridge->setFrameWindowState($hwndFrame, 1);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTMAXBUTTON) {
                $this->bridge->toggleFrameMaximize($hwndFrame);
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTCAPTION || ($hit >= CvbWin32HitRouter::HTLEFT && $hit <= CvbWin32HitRouter::HTBOTTOMRIGHT)) {
                if ($this->bridge->callWin32('user32.dll', 'IsZoomed', [$hwndFrame]) !== 0) {
                    return true;
                }
                $this->hitRouter->applyResizeCursorForHit($hit);
                $this->dragSizer->dragOrSizeWindow(
                    $form,
                    $hwndFrame,
                    $hit,
                    $rectPtr,
                    $ptPtr,
                    $msgPtr,
                    'MDIForm',
                    480,
                    320,
                    function (int $l, int $t, int $w, int $h, bool $isMove) use ($form, $hwndFrame, $hwndClient, $rectPtr): void {
                        if ($isMove) {
                            $this->dragSizer->fireEvent('MDIForm', 'Move', $form, [$l, $t]);
                        } else {
                            $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                            $this->dragSizer->fireEvent('MDIForm', 'Resize', $form, [$w, $h]);
                        }
                    }
                );
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
        }

        if ($msgHwnd === $hwndFrame && $uMsg === self::WM_SYSCOMMAND) {
            $sysCmd = $wParam & 0xFFF0;
            if ($sysCmd === self::SC_CLOSE) {
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return !$this->hitRouter->requestFormClose($form, $hwndFrame, 0);
            }
            if ($sysCmd === self::SC_MAXIMIZE || $sysCmd === self::SC_RESTORE || $sysCmd === self::SC_MINIMIZE) {
                $targetState = match ($sysCmd) {
                    self::SC_MAXIMIZE => 2,
                    self::SC_MINIMIZE => 1,
                    default           => 0,
                };
                $this->bridge->setFrameWindowState($hwndFrame, $targetState);
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
            if ($sysCmd === self::SC_MOVE || $sysCmd === self::SC_SIZE) {
                if ($this->bridge->callWin32('user32.dll', 'IsZoomed', [$hwndFrame]) !== 0) {
                    return true;
                }
                $hit = ($sysCmd === self::SC_MOVE) ? CvbWin32HitRouter::HTCAPTION : CvbWin32HitRouter::HTBOTTOMRIGHT;
                $this->dragSizer->dragOrSizeWindow($form, $hwndFrame, $hit, $rectPtr, $ptPtr, $msgPtr, 'MDIForm', 480, 320);
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
        }

        if ($msgHwnd === $hwndFrame && $uMsg === self::WM_NCLBUTTONDBLCLK && ($wParam & 0xFFFF) === CvbWin32HitRouter::HTCAPTION) {
            $this->bridge->toggleFrameMaximize($hwndFrame);
            $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
            CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
            return true;
        }

        // 3. Inner MDI Child Document Title-Bar & 8-Way Border Drag/Resize inside MDICLIENT
        if ($msgHwnd === $form->hwnd && ($uMsg === self::WM_NCLBUTTONDOWN || $uMsg === self::WM_LBUTTONDOWN)) {
            $hit = ($uMsg === self::WM_NCLBUTTONDOWN)
                ? ($wParam & 0xFFFF)
                : $this->hitRouter->detectFrameHitZone($form->hwnd, $ptX, $ptY, $rectPtr);

            if ($hit === CvbWin32HitRouter::HTCLOSE) {
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                if ($this->hitRouter->requestFormClose($form, $form->hwnd, 0)) {
                    $form->hwnd = 0;
                }
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTMINBUTTON) {
                $this->bridge->setMdiChildState($hwndClient, $form->hwnd, 1);
                $this->dragSizer->syncAndEmitBounds($form, $rectPtr);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTMAXBUTTON) {
                $this->bridge->toggleMdiChildMaximize($hwndClient, $form->hwnd);
                $this->dragSizer->syncAndEmitBounds($form, $rectPtr);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTCAPTION || ($hit >= CvbWin32HitRouter::HTLEFT && $hit <= CvbWin32HitRouter::HTBOTTOMRIGHT)) {
                if ($this->bridge->callWin32('user32.dll', 'IsZoomed', [$form->hwnd]) !== 0) {
                    return true;
                }
                $this->hitRouter->applyResizeCursorForHit($hit);
                $this->dragSizer->dragOrSizeWindow(
                    $form,
                    $form->hwnd,
                    $hit,
                    $rectPtr,
                    $ptPtr,
                    $msgPtr,
                    $form->name,
                    180,
                    120,
                    function () use ($form, $rectPtr): void {
                        $this->dragSizer->syncAndEmitBounds($form, $rectPtr);
                    }
                );
                $this->bridge->callWin32('user32.dll', 'InvalidateRect', [$form->hwnd, 0, 1]);
                CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
                return true;
            }
        }

        if ($msgHwnd === $form->hwnd && $uMsg === self::WM_NCLBUTTONDBLCLK && ($wParam & 0xFFFF) === CvbWin32HitRouter::HTCAPTION) {
            $this->bridge->toggleMdiChildMaximize($hwndClient, $form->hwnd);
$this->dragSizer->syncAndEmitBounds($form, $rectPtr);
CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
return true;
}
return null;
}
}