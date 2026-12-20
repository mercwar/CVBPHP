<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWebBrowserHitTest.php';

class CvbWebBrowserChrome
{
    public const WM_NCLBUTTONDOWN = 0x00A1;
    public const WM_SYSCOMMAND    = 0x0112;
    public const WM_MDIACTIVATE   = 0x0222;

    public const SC_MINIMIZE      = 0xF020;
    public const SC_MAXIMIZE      = 0xF030;
    public const SC_CLOSE         = 0xF060;
    public const SC_RESTORE       = 0xF120;

    private static bool $wasLButtonDown = false;
    private static int $activeMode      = 0;
    private static int $activeHwnd      = 0;
    private static int $activeHit       = 0;
    private static int $startMouseX     = 0;
    private static int $startMouseY     = 0;
    private static int $origX           = 0;
    private static int $origY           = 0;
    private static int $origW           = 0;
    private static int $origH           = 0;

    /** @var array<int, array{maximized: bool, x: int, y: int, w: int, h: int}> */
    private static array $restoreState = array();

    public static function resetMouseState(): void
    {
        self::$wasLButtonDown = false;
        self::$activeMode     = 0;
        self::$activeHwnd     = 0;
    }

    public static function handleWindowChrome(
        object $bridge,
        int $hwndChild,
        int $hwndClient,
        int $msgHwnd,
        int $uMsg,
        int $wParam
    ): bool {
        $isLDown  = (((int) $bridge->callWin32('user32.dll', 'GetAsyncKeyState', array(0x01)) & 0x8000) !== 0);
        $justDown = ($isLDown && !self::$wasLButtonDown);
        self::$wasLButtonDown = $isLDown;

        if (self::$activeMode !== 0 && self::$activeHwnd === $hwndChild) {
            if (!$isLDown) {
                self::$activeMode = 0;
                self::$activeHwnd = 0;
                CvbWebBrowserWindow::layoutBrowser($bridge, $hwndChild);
                return true;
            }
            self::stepActiveDragOrResize($bridge, $hwndChild);
            return true;
        }

        $isNcClick = ($msgHwnd === $hwndChild && $uMsg === self::WM_NCLBUTTONDOWN);
        if ($justDown || $isNcClick) {
            $hit = $isNcClick ? ($wParam & 0xFFFF) : CvbWebBrowserHitTest::hitTestChildChrome($bridge, $hwndChild);
            if ($hit > 1) {
                if ($hwndClient !== 0) {
                    $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIACTIVATE, $hwndChild, 0));
                }
                $bridge->callWin32('user32.dll', 'SetWindowPos', array($hwndChild, 0, 0, 0, 0, 0, 0x0003));

                if ($hit === CvbWebBrowserHitTest::HTCLOSE) {
                    unset(self::$restoreState[$hwndChild]);
                    CvbWebBrowserWindow::closeBrowserMdi($bridge, $hwndChild);
                    return true;
                }
                if ($hit === CvbWebBrowserHitTest::HTMINBUTTON) {
                    $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 6));
                    return true;
                }
                if ($hit === CvbWebBrowserHitTest::HTMAXBUTTON) {
                    self::toggleMaximize($bridge, $hwndChild, $hwndClient);
                    return true;
                }
                if ($hit === CvbWebBrowserHitTest::HTCAPTION) {
                    self::beginDragOrResize($bridge, $hwndChild, 1, $hit);
                    return true;
                }
                if ($hit >= CvbWebBrowserHitTest::HTLEFT && $hit <= CvbWebBrowserHitTest::HTBOTTOMRIGHT) {
                    self::beginDragOrResize($bridge, $hwndChild, 2, $hit);
                    return true;
                }
            }
        }

        if ($msgHwnd === $hwndChild && $uMsg === self::WM_SYSCOMMAND) {
            $sc = $wParam & 0xFFF0;
            if ($sc === self::SC_CLOSE) {
                unset(self::$restoreState[$hwndChild]);
                CvbWebBrowserWindow::closeBrowserMdi($bridge, $hwndChild);
                return true;
            }
            if ($sc === self::SC_MINIMIZE) {
                $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 6));
                return true;
            }
            if ($sc === self::SC_MAXIMIZE || $sc === self::SC_RESTORE) {
                self::toggleMaximize($bridge, $hwndChild, $hwndClient);
                return true;
            }
        }

        return false;
    }

    public static function toggleMaximize(object $bridge, int $hwndChild, int $hwndClient): void
    {
        if ($hwndClient === 0) {
            $hwndClient = (int) $bridge->callWin32('user32.dll', 'GetParent', array($hwndChild));
        }
        if ($hwndClient === 0) {
            return;
        }

        $isMax = self::$restoreState[$hwndChild]['maximized'] ?? false;
        if ($isMax) {
            $prev = self::$restoreState[$hwndChild];
            self::$restoreState[$hwndChild]['maximized'] = false;
            $bridge->callWin32('user32.dll', 'MoveWindow', array($hwndChild, $prev['x'], $prev['y'], $prev['w'], $prev['h'], 1));
            CvbWebBrowserWindow::layoutBrowser($bridge, $hwndChild);
            return;
        }

        [$nx, $ny, $nw, $nh] = CvbWebBrowserHitTest::getChildRelativeBounds($bridge, $hwndChild, $hwndClient);
        self::$restoreState[$hwndChild] = array(
            'maximized' => true,
            'x'         => $nx,
            'y'         => $ny,
            'w'         => max(460, $nw),
            'h'         => max(300, $nh),
        );

        $rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $bridge->callWin32('user32.dll', 'GetClientRect', array($hwndClient, $rectPtr));
        $mw = max(460, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8)));
        $mh = max(300, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12)));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));

        $bridge->callWin32('user32.dll', 'MoveWindow', array($hwndChild, 0, 0, $mw, $mh, 1));
        CvbWebBrowserWindow::layoutBrowser($bridge, $hwndChild);
    }

    private static function beginDragOrResize(object $bridge, int $hwndChild, int $mode, int $hit): void
    {
        $hwndParent = (int) $bridge->callWin32('user32.dll', 'GetParent', array($hwndChild));
        if ($hwndParent === 0) {
            return;
        }

        $ptPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));
        $bridge->callWin32('user32.dll', 'GetCursorPos', array($ptPtr));
        self::$startMouseX = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 0));
        self::$startMouseY = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 4));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));

        [$ox, $oy, $ow, $oh] = CvbWebBrowserHitTest::getChildRelativeBounds($bridge, $hwndChild, $hwndParent);
        self::$origX      = $ox;
        self::$origY      = $oy;
        self::$origW      = $ow;
        self::$origH      = $oh;
        self::$activeMode = $mode;
        self::$activeHwnd = $hwndChild;
        self::$activeHit  = $hit;

        if (isset(self::$restoreState[$hwndChild])) {
            self::$restoreState[$hwndChild]['maximized'] = false;
        }
    }

    private static function stepActiveDragOrResize(object $bridge, int $hwndChild): void
    {
        $ptPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));
        $bridge->callWin32('user32.dll', 'GetCursorPos', array($ptPtr));
        $dx = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 0)) - self::$startMouseX;
        $dy = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($ptPtr, 4)) - self::$startMouseY;
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));

        if (self::$activeMode === 1) {
            $nx = max(0, self::$origX + $dx);
            $ny = max(0, self::$origY + $dy);
            $bridge->callWin32('user32.dll', 'MoveWindow', array($hwndChild, $nx, $ny, self::$origW, self::$origH, 1));
            return;
        }

        $hit          = self::$activeHit;
        $resizeLeft   = in_array($hit, array(CvbWebBrowserHitTest::HTLEFT, CvbWebBrowserHitTest::HTTOPLEFT, CvbWebBrowserHitTest::HTBOTTOMLEFT), true);
        $resizeRight  = in_array($hit, array(CvbWebBrowserHitTest::HTRIGHT, CvbWebBrowserHitTest::HTTOPRIGHT, CvbWebBrowserHitTest::HTBOTTOMRIGHT), true);
        $resizeTop    = in_array($hit, array(CvbWebBrowserHitTest::HTTOP, CvbWebBrowserHitTest::HTTOPLEFT, CvbWebBrowserHitTest::HTTOPRIGHT), true);
        $resizeBottom = in_array($hit, array(CvbWebBrowserHitTest::HTBOTTOM, CvbWebBrowserHitTest::HTBOTTOMLEFT, CvbWebBrowserHitTest::HTBOTTOMRIGHT), true);

        $nx = self::$origX;
        $ny = self::$origY;
        $nw = self::$origW;
        $nh = self::$origH;

        if ($resizeRight) {
            $nw = max(460, self::$origW + $dx);
        }
        if ($resizeBottom) {
            $nh = max(260, self::$origH + $dy);
        }
        if ($resizeLeft) {
            $nw = max(460, self::$origW - $dx);
            $nx = max(0, self::$origX + (self::$origW - $nw));
        }
        if ($resizeTop) {
            $nh = max(260, self::$origH - $dy);
            $ny = max(0, self::$origY + (self::$origH - $nh));
        }

        $bridge->callWin32('user32.dll', 'MoveWindow', array($hwndChild, $nx, $ny, $nw, $nh, 1));
        CvbWebBrowserWindow::layoutBrowser($bridge, $hwndChild);
    }
}
