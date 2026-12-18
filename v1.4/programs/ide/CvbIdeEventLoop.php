<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Win32 Message Pump & Debounced Resize Handler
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

        $lastNormalRect = [
            'x' => (int) $winState['x'],
            'y' => (int) $winState['y'],
            'w' => (int) $winState['w'],
            'h' => (int) $winState['h'],
        ];

        $clientSz      = AvisRegState::getClientSize($hwndFrame);
        $settledCw     = (int) ($clientSz['cw'] ?? 0);
        $settledCh     = (int) ($clientSz['ch'] ?? 0);
        $pendingCw     = $settledCw;
        $pendingCh     = $settledCh;
        $resizePending = false;
        $lastChangeMs  = 0.0;

        // Track individual MDI child window sizes so maximizing/resizing a child updates its inner controls
        $settledChildSig = '';
        $pendingChildSig = '';
        $childPending    = false;
        $lastChildMs     = 0.0;

        while ((int) AvisWin32::IsWindow($hwndFrame) !== 0) {
            if (AvisWinCtrl::pumpMessages($this->ide->docks->hwndMdiClient, 64) < 0) {
                break;
            }

            $nowMs = microtime(true) * 1000.0;

            // 1. Debounced main frame resize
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

            // 2. Debounced MDI child resize (when Console, Code Editor, or WebView2 is maximized/resized)
            // Debounced MDI child resize (triggers once 100ms after Console/Code/WebView2 stops resizing)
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


            // 3. Track normal (non-maximized, non-minimized) window bounds for Registry save on exit
            $frameStyle = (int) AvisWin32::GetWindowLongPtrA($hwndFrame, -16);
            if (($frameStyle & 0x01000000) === 0 && ($frameStyle & 0x20000000) === 0) {
                $curRect = AvisRegState::getWindowRect($hwndFrame);
                if ($curRect['w'] >= 480 && $curRect['h'] >= 320) {
                    $lastNormalRect = $curRect;
                }
            }

            $targets = array_merge([$hwndFrame], $this->ide->children->getWindowHandles());
            foreach ($targets as $targetHwnd) {
                if ($targetHwnd === 0) {
                    continue;
                }
                while (($cmd = AvisWinCtrl::popCommand($targetHwnd)) !== null) {
                    $this->ide->commandRouter->handleCommand((int) $cmd['ctrlId'], (int) $cmd['notifyCode']);
                }
            }

            $dosOut = AvisConsole::readOutput(16384);
            if ($dosOut !== '') {
                $this->ide->children->appendLog($dosOut);
            }

            if ($this->ide->children->hWv2View !== 0) {
                AvisWv2::pumpEvents(8);
            }

            AvisWin32::Sleep(10);
        }

        // Persist final window position, size, and maximized state to Registry
        AvisRegState::saveWindowPlacement($hwndFrame, 'MainFrame', $lastNormalRect);
    }

    private function getMdiChildrenSizeSignature(): string
    {
        $parts = [];
        foreach ($this->ide->children->getWindowHandles() as $hwnd) {
            if ($hwnd === 0) {
                continue;
            }
            $r       = AvisRegState::getWindowRect($hwnd);
            $parts[] = $hwnd . ':' . ((int) ($r['w'] ?? 0)) . 'x' . ((int) ($r['h'] ?? 0));
        }
        return implode('|', $parts);
    }
}
