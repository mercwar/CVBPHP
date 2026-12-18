<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Win32 Message Pump, Tray Menu & TreeView Context Menu Handler
 * Location: programs\ide\CvbIdeEventLoop.php
 */
final class CvbIdeEventLoop
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    /**
     * @param array<string, mixed> $winState
     */
    public function run(array $winState): void
    {
        $hwndFrame = $this->ide->frameManager->hwndFrame;

        $lastNormalRect = array(
            'x' => (int) $winState['x'],
            'y' => (int) $winState['y'],
            'w' => (int) $winState['w'],
            'h' => (int) $winState['h'],
        );

        $clientSz      = AvisRegState::getClientSize($hwndFrame);
        $settledCw     = (int) ($clientSz['cw'] ?? 0);
        $settledCh     = (int) ($clientSz['ch'] ?? 0);
        $pendingCw     = $settledCw;
        $pendingCh     = $settledCh;
        $resizePending = false;
        $lastChangeMs  = 0.0;

        $settledChildSig = '';
        $pendingChildSig = '';
        $childPending    = false;
        $lastChildMs     = 0.0;

        $wasRButtonDown  = false;

        while ((int) AvisWin32::IsWindow($hwndFrame) !== 0) {
                       // 1. Detect right-click on Property Inspector, Designer TreeView, or Existing AvisTray Icon
            $rState          = (int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x02);
            $isRButtonDown   = (($rState & 0x8000) !== 0);
            $rButtonPressed  = ($isRButtonDown && !$wasRButtonDown) || (($rState & 0x0001) !== 0);
            $rButtonReleased = (!$isRButtonDown && $wasRButtonDown);

            if ($rButtonReleased) {
                $hPropertyTree = $this->ide->docks->propertyTree->hwndTree;
                $hDesignerTree = $this->ide->docks->designerTree->hwndTree;

                if ($hPropertyTree !== 0 && $this->isCursorOverHwnd($hPropertyTree)) {
                    AvisWinCtrl::pumpMessages($this->ide->docks->hwndMdiClient, 16);
                    $ctxCmd = $this->ide->docks->propertyTree->showContextMenu($hwndFrame);
                    if ($ctxCmd !== 0) {
                        $this->ide->commandRouter->handleCommand($ctxCmd, 0);
                    }
                } elseif ($hDesignerTree !== 0 && $this->isCursorOverHwnd($hDesignerTree)) {
                    AvisWinCtrl::pumpMessages($this->ide->docks->hwndMdiClient, 16);
                    $ctxCmd = $this->ide->docks->designerTree->showContextMenu($hwndFrame);
                    if ($ctxCmd !== 0) {
                        $this->ide->commandRouter->handleCommand($ctxCmd, 0);
                    }
                }
            }

            $this->ide->frameManager->pollTrayMenu($rButtonPressed);
            $wasRButtonDown = $isRButtonDown;



            if (AvisWinCtrl::pumpMessages($this->ide->docks->hwndMdiClient, 64) < 0) {
                break;
            }

            $nowMs = microtime(true) * 1000.0;

            // 2. Debounced main frame resize
            $curClient = AvisRegState::getClientSize($hwndFrame);
            $curCw     = (int) ($curClient['cw'] ?? 0);
            $curCh     = (int) ($curClient['ch'] ?? 0);

            if ($curCw > 200 && $curCh > 200) {
                if ($curCw !== $pendingCw || $curCh !== $pendingCh) {
                    $pendingCw     = $curCw;
                    $pendingCh     = $curCh;
                    $resizePending = true;
                    $lastChangeMs  = $nowMs;
                } elseif ($resizePending && ($nowMs - $lastChangeMs) >= 120.0) {
                    $resizePending = false;
                    if ($pendingCw !== $settledCw || $pendingCh !== $settledCh) {
                        $settledCw = $pendingCw;
                        $settledCh = $pendingCh;

                        $this->ide->docks->resize($hwndFrame);
                        $this->ide->frameManager->setMdiCanvasBlack();
                        $this->ide->children->resize(true);
                        $this->ide->frameManager->forceRepaintAll();
                    }
                }
            }

            // 3. Debounced MDI child resize
            $curChildSig = $this->getMdiChildrenSizeSignature();
            if ($curChildSig !== $pendingChildSig) {
                $pendingChildSig = $curChildSig;
                $childPending    = true;
                $lastChildMs     = $nowMs;
            } elseif ($childPending && ($nowMs - $lastChildMs) >= 100.0) {
                $childPending = false;
                if ($pendingChildSig !== $settledChildSig) {
                    $settledChildSig = $pendingChildSig;
                    $this->ide->children->resize(true);
                }
            }

            // 4. Track normal window bounds for Registry save on exit
            $frameStyle = (int) AvisWin32::GetWindowLongPtrA($hwndFrame, -16);
            if (($frameStyle & 0x01000000) === 0 && ($frameStyle & 0x20000000) === 0) {
                $curRect = AvisRegState::getWindowRect($hwndFrame);
                if ($curRect['w'] >= 480 && $curRect['h'] >= 320) {
                    $lastNormalRect = $curRect;
                }
            }

            // 5. Route WM_COMMAND events from main frame and all MDI children
            $targets = array_merge(array($hwndFrame), $this->ide->children->getWindowHandles());
            foreach ($targets as $targetHwnd) {
                if ($targetHwnd === 0) {
                    continue;
                }
                while (($cmd = AvisWinCtrl::popCommand($targetHwnd)) !== null) {
                    $this->ide->commandRouter->handleCommand((int) $cmd['ctrlId'], (int) $cmd['notifyCode']);
                }
            }

            // 6. Sync Project Explorer, Ctags & VB6 TreeView Selections
            $this->ide->ctags->pollIdeSync($this->ide);
            $this->ide->commandRouter->pollTreeSelections();

            // 7. Drain background DOS output
            $dosOut = AvisConsole::readOutput(16384);
            if ($dosOut !== '') {
                $this->ide->children->appendLog($dosOut);
            }

            // 8. Pump WebView2 browser events
            $hWv2 = $this->ide->children->webViewChild->hWv2View;
            if ($hWv2 !== 0) {
                AvisWv2::pumpEvents(8);
            }

            AvisWin32::Sleep(10);
        }

        AvisRegState::saveWindowPlacement($hwndFrame, 'MainFrame', $lastNormalRect);
    }

    private function getMdiChildrenSizeSignature(): string
    {
        $parts = array();
        foreach ($this->ide->children->getWindowHandles() as $hwnd) {
            if ($hwnd === 0) {
                continue;
            }
            $r       = AvisRegState::getWindowRect($hwnd);
            $parts[] = $hwnd . ':' . ((int) ($r['w'] ?? 0)) . 'x' . ((int) ($r['h'] ?? 0));
        }
        return implode('|', $parts);
    }

    private function isCursorOverHwnd(int $hwnd): bool
    {
        if ($hwnd === 0) {
            return false;
        }

        $pPt   = AvisCore::alloc(8);
        $pRect = AvisCore::alloc(16);
        if ($pPt === 0 || $pRect === 0) {
            if ($pPt !== 0) AvisCore::free($pPt);
            if ($pRect !== 0) AvisCore::free($pRect);
            return false;
        }

        try {
            AvisCore::call('user32.dll', 'GetCursorPos', $pPt);
            AvisCore::call('user32.dll', 'GetWindowRect', $hwnd, $pRect);

            $cx     = (int) AvisCore::readI32($pPt, 0);
            $cy     = (int) AvisCore::readI32($pPt, 4);
            $left   = (int) AvisCore::readI32($pRect, 0);
            $top    = (int) AvisCore::readI32($pRect, 4);
            $right  = (int) AvisCore::readI32($pRect, 8);
            $bottom = (int) AvisCore::readI32($pRect, 12);

            return ($cx >= $left && $cx <= $right && $cy >= $top && $cy <= $bottom);
        } finally {
            AvisCore::free($pRect);
            AvisCore::free($pPt);
        }
    }
}
