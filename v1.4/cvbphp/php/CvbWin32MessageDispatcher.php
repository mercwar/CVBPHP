<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32FrameHandler.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTrayIcon.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32NotifyRouter.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32CommandRouter.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32PaintRouter.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32InputRouter.php';

class CvbWin32MessageDispatcher
{
    public const WM_SIZE             = 0x0005;
    public const WM_ACTIVATE         = 0x0006;
    public const WM_PAINT            = 0x000F;
    public const WM_ERASEBKGND       = 0x0014;
    public const WM_WINDOWPOSCHANGED = 0x0047;
    public const WM_NOTIFY           = 0x004E;
    public const WM_CONTEXTMENU      = 0x007B;
    public const WM_COMMAND          = 0x0111;
    public const WM_TIMER            = 0x0113;
    public const WM_LBUTTONDOWN      = 0x0201;
    public const WM_LBUTTONUP        = 0x0202;
    public const WM_LBUTTONDBLCLK    = 0x0203;
    public const WM_RBUTTONDOWN      = 0x0204;
    public const WM_RBUTTONUP        = 0x0205;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;
    private CvbWin32HitRouter $hitRouter;
    public CvbWin32FrameHandler $frameHandler;
    public CvbWin32NotifyRouter $notifyRouter;
    public CvbWin32CommandRouter $commandRouter;
    public CvbWin32PaintRouter $paintRouter;
    public CvbWin32InputRouter $inputRouter;

    public function __construct(
        CvbWin32Bridge $bridge,
        CvbWindowDragSizer $dragSizer,
        CvbWin32HitRouter $hitRouter
    ) {
        $this->bridge        = $bridge;
        $this->dragSizer     = $dragSizer;
        $this->hitRouter     = $hitRouter;
        $this->frameHandler  = new CvbWin32FrameHandler($bridge, $dragSizer, $hitRouter);
        $this->notifyRouter  = new CvbWin32NotifyRouter($bridge, $dragSizer, $hitRouter);
        $this->commandRouter = new CvbWin32CommandRouter($bridge, $dragSizer, $hitRouter);
        $this->paintRouter   = new CvbWin32PaintRouter($bridge, $dragSizer);
        $this->inputRouter   = new CvbWin32InputRouter($bridge, $dragSizer);
    }

    /**
     * @param array<int, string> $hwndToControl
     */
    public function handleMessage(
        object $form,
        int $hwndFrame,
        int $hwndClient,
        array $hwndToControl,
        int $msgPtr,
        int $rectPtr,
        int $ptPtr,
        int $psPtr
    ): bool {
        $this->paintRouter->enforceSidebarAndMdiClip($form, $hwndFrame, $hwndClient, $rectPtr);

        $msgHwnd     = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', array($msgPtr, 0));
        $uMsg        = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($msgPtr, 8));
        $wParam      = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', array($msgPtr, 16));
        $lParam      = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', array($msgPtr, 24));
        [$ptX, $ptY] = $this->dragSizer->readCursorPos($ptPtr);

        // Hover-switch active top-level menu dropdowns when pointer moves across the menu bar
        if ($uMsg === self::WM_TIMER && ($wParam & 0xFFFF) === 9911 && CvbWin32HitRouter::$hoverActiveIdx >= 0) {
            $hBar  = CvbWin32HitRouter::$hoverMenuBar;
            $hFrm  = CvbWin32HitRouter::$hoverFrame;
            $count = ($hBar !== 0) ? (int) $this->bridge->callWin32('user32.dll', 'GetMenuItemCount', array($hBar)) : 0;
            if ($count > 0) {
                $hit = $this->hitRouter->findMenuBarItemAtPoint($hFrm, $hBar, $count, $ptX, $ptY, $rectPtr);
                if ($hit !== null && $hit[0] !== CvbWin32HitRouter::$hoverActiveIdx) {
                    CvbWin32HitRouter::$hoverNextIdx = $hit[0];
                    $this->bridge->callWin32('user32.dll', 'EndMenu', array());
                }
            }
            return true;
        }

        // 0. Tray Icon Callback
        if ($msgHwnd === $hwndFrame && $uMsg === CvbTrayIcon::WM_TRAYICON) {
            if (isset($form->trayIcon) && $form->trayIcon instanceof CvbTrayIcon) {
                return $form->trayIcon->handleTrayEvent($form, $lParam, $ptPtr, $rectPtr);
            }
            return true;
        }

        // 1. Paint & Background Erase
        if ($uMsg === self::WM_ERASEBKGND || $uMsg === self::WM_PAINT) {
            if ($this->paintRouter->handlePaintOrErase($form, $hwndFrame, $hwndClient, $msgHwnd, $uMsg, $wParam, $psPtr, $rectPtr)) {
                return true;
            }
        }

        // 2. Direct Right-Click & Double-Click on any of the 4 Docked Trees
        if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            $isRight  = in_array($uMsg, array(self::WM_RBUTTONDOWN, self::WM_RBUTTONUP, self::WM_CONTEXTMENU), true);
            $isDblClk = ($uMsg === self::WM_LBUTTONDBLCLK);

            if ($isRight || $isDblClk) {
                $packedPt = ($ptX & 0xFFFF) | (($ptY & 0xFFFF) << 16);
                $hAtPt    = $this->bridge->callWin32('user32.dll', 'WindowFromPoint', array($packedPt));

                foreach ($form->tabSidebar->panels as $panel) {
                    if (!$panel->attached || $panel->hTree === 0) {
                        continue;
                    }
                    $matchesTree = ($msgHwnd === $panel->hTree)
                        || ($hAtPt === $panel->hTree)
                        || ($this->bridge->callWin32('user32.dll', 'IsChild', array($panel->hTree, $msgHwnd)) !== 0)
                        || ($hAtPt !== 0 && $this->bridge->callWin32('user32.dll', 'IsChild', array($panel->hTree, $hAtPt)) !== 0);

                    if ($matchesTree) {
                        if ($isRight) {
                            while (($this->bridge->callWin32('user32.dll', 'GetAsyncKeyState', array(0x02)) & 0x8000) !== 0) {
                                $this->bridge->callWin32('kernel32.dll', 'Sleep', array(5));
                            }
                            return $this->notifyRouter->handleTreeRightClickAtCursor($form, $panel, $ptX, $ptY);
                        }
                        return $this->notifyRouter->handleTreeDoubleClickAtCursor($form, $panel, $ptX, $ptY);
                    }
                }
            }
        }

        // 2b. WM_NOTIFY (Tab Sidebar Toggle, Tree DblClick, Win 3.1 Browser Icon DblClick)
        if ($uMsg === self::WM_NOTIFY && $lParam !== 0) {
            if ($this->notifyRouter->handleNotify($form, $hwndFrame, $hwndClient, $msgHwnd, $lParam, $ptX, $ptY, $rectPtr)) {
                return true;
            }
        }

        // Direct click toggle on any of the 4 sidebar tab buttons (7101..7104)
        if ($uMsg === self::WM_LBUTTONUP && isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            if ($form->tabSidebar->isTabButtonHwnd($msgHwnd)) {
                // Let Windows finish button release state, then toggle panel & depressed emoji
                $this->bridge->callWin32('user32.dll', 'TranslateMessage', array($msgPtr));
                $this->bridge->callWin32('user32.dll', 'DispatchMessageA', array($msgPtr));

                [$fw, $fh] = $this->dragSizer->readClientSize($hwndFrame, $rectPtr);
                if ($form->tabSidebar->toggleFromButtonHwnd($msgHwnd, $fw, $fh)) {
                    $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                    $this->paintRouter->invalidateSidebarLabels($form);
                    if (class_exists('CvbProjectSession')) {
                        CvbProjectSession::saveFullSnapshot($form);
                    }
                }
                return true;
            }
        }

        // 3. Runtime MDI child window title-bar / border drag, resize & close
        if ($this->commandRouter->handleRuntimeChildChrome($form, $hwndClient, $msgHwnd, $uMsg, $wParam, $ptX, $ptY, $msgPtr, $rectPtr, $ptPtr)) {
            $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
            $this->paintRouter->invalidateSidebarLabels($form);
            return true;
        }

        // 4. Primary Frame & MDI Child Title-Bar / Border Chrome Events
        $chromeResult = $this->frameHandler->handleFrameOrChildChrome(
            $form,
            $hwndFrame,
            $hwndClient,
            $msgHwnd,
            $uMsg,
            $wParam,
            $ptX,
            $ptY,
            $msgPtr,
            $rectPtr,
            $ptPtr
        );
        if ($chromeResult !== null) {
            $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
            $this->paintRouter->invalidateSidebarLabels($form);
            return $chromeResult;
        }

        // 5. Menu Bar, Sidebar Tab Buttons (7101..7104), Scintilla Edit & MDI Commands
        if ($uMsg === self::WM_COMMAND) {
            $cmdId = $wParam & 0xFFFF;
            if ($cmdId >= 7101 && $cmdId <= 7104 && isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
                // Keyboard activation (Space/Enter) when button wasn't clicked via WM_LBUTTONUP
                $hBtn = $form->tabSidebar->tabButtons[$cmdId - 7101] ?? 0;
                if ($hBtn !== 0) {
                    $chk = (int) $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hBtn, 0x00F0, 0, 0));
                    $wantBit = ($chk === 1) ? 1 : 0;
                    $curBit  = (($form->tabSidebar->activeMask & (1 << ($cmdId - 7101))) !== 0) ? 1 : 0;
                    if ($wantBit !== $curBit) {
                        [$fw, $fh] = $this->dragSizer->readClientSize($hwndFrame, $rectPtr);
                        $form->tabSidebar->toggleBit($cmdId - 7101, $fw, $fh);
                        $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                        $this->paintRouter->invalidateSidebarLabels($form);
                        if (class_exists('CvbProjectSession')) {
                            CvbProjectSession::saveFullSnapshot($form);
                        }
                    }
                }
                return true;
            }

            $cmdRes = $this->commandRouter->handleCommand($form, $hwndFrame, $hwndClient, $cmdId, $rectPtr, $ptPtr);
            if ($cmdRes !== null) {
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                $this->paintRouter->invalidateSidebarLabels($form);
                return $cmdRes;
            }
        }

        if ($hwndClient !== 0) {
            $this->bridge->callWin32('user32.dll', 'TranslateMDISysAccel', array($hwndClient, $msgPtr));
        }
        $this->bridge->callWin32('user32.dll', 'TranslateMessage', array($msgPtr));
        $this->bridge->callWin32('user32.dll', 'DispatchMessageA', array($msgPtr));

        // Pin MDICLIENT strictly to the left of the right-docked sidebar after DefFrameProcA / DispatchMessageA
        if (in_array($uMsg, array(self::WM_SIZE, self::WM_WINDOWPOSCHANGED, self::WM_ACTIVATE, self::WM_LBUTTONDOWN, self::WM_LBUTTONUP), true)) {
            $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
            $this->paintRouter->invalidateSidebarLabels($form);
        }

        // 6. Control & Client Window Input Events
        $this->inputRouter->handleControlAndClientEvents(
            $form,
            $hwndToControl,
            $msgHwnd,
            $uMsg,
            $wParam,
            $lParam,
            $ptX,
            $ptY,
            $rectPtr,
            $ptPtr
        );

        return true;
    }

public function handleFormPaint(object $form, int $psPtr, int $rectPtr): void
{
$this->paintRouter->handleFormPaint($form, $psPtr, $rectPtr);
}
}