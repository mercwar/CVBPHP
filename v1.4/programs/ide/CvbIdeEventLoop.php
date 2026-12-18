<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Win32 Message Pump, Tray Menu, Enter-Key Triggers & Context Menu Handler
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
        $wasEnterDown    = false;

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

            if ((int) AvisWin32::IsWindow($hwndFrame) === 0) {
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

            // 4. Route WM_COMMAND events from main frame and all MDI children
            $targets = array_merge(array($hwndFrame), $this->ide->children->getWindowHandles());
            foreach ($targets as $targetHwnd) {
                if ($targetHwnd === 0) {
                    continue;
                }
                while (($cmd = AvisWinCtrl::popCommand($targetHwnd)) !== null) {
                    $this->ide->commandRouter->handleCommand((int) $cmd['ctrlId'], (int) $cmd['notifyCode']);
                }
            }

            // 5. Sync Project Explorer, Ctags & VB6 TreeView Selections
            $this->ide->ctags->pollIdeSync($this->ide);
            $this->ide->commandRouter->pollTreeSelections();

            // 5b. Poll non-blocking Symbol Browser & FireGem MDI child windows
            if ($this->ide->symbolBrowser !== null && !$this->ide->symbolBrowser->tick()) {
                $this->ide->symbolBrowser = null;
            }
            if ($this->ide->fireGem !== null && !$this->ide->fireGem->tick()) {
                $this->ide->fireGem = null;
            }

            // 5c. Enter-key (VK_RETURN) triggers for Browser Go, Console Send, Property Apply, and FireGem Send
            $enterState   = (int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x0D);
            $isEnterDown  = (($enterState & 0x8000) !== 0);
            $enterPressed = ($isEnterDown && !$wasEnterDown);
            $wasEnterDown = $isEnterDown;

            if ($enterPressed) {
                $this->dispatchEnterKeyForFocusedControl();
            }

            // 6. Drain background DOS output
            $dosOut = AvisConsole::readOutput(16384);
            if ($dosOut !== '') {
                $this->ide->children->appendLog($dosOut);
            }

            // 7. Pump WebView2 browser events
            $hWv2 = $this->ide->children->webViewChild->hWv2View;
            if ($hWv2 !== 0) {
                AvisWv2::pumpEvents(8);
            }

            AvisWin32::Sleep(10);
        }
    }

    private function dispatchEnterKeyForFocusedControl(): void
    {
        $hFocus = (int) AvisWin32::GetFocus();
        if ($hFocus === 0) {
            return;
        }

        $hParent = (int) AvisWin32::GetParent($hFocus);

        // 1. Dark-Com Browser URL ComboBox -> Go
        $webView = $this->ide->children->webViewChild ?? null;
        if ($webView !== null && $webView->hwndComboUrl !== 0) {
            if ($hFocus === $webView->hwndComboUrl || $hParent === $webView->hwndComboUrl) {
                $this->ide->commandRouter->handleCommand(CvbIdeWebViewChild::BTN_WV2_GO, 0);
                return;
            }
        }

        // 2. Console Command Input -> Send
        $hConsoleInput = (int) ($this->ide->children->hwndConsoleInput ?? 0);
        if ($hConsoleInput !== 0 && $hFocus === $hConsoleInput) {
            $btnConsoleSend = (int) ($this->ide->children->cmdConsoleSend ?? 0);
            if ($btnConsoleSend !== 0) {
                $this->ide->commandRouter->handleCommand($btnConsoleSend, 0);
            }
            return;
        }

        // 3. Property Inspector Value Input -> Apply
        $propInspector = $this->ide->docks->propertyTree ?? null;
        if ($propInspector !== null) {
            $hPropEdit = (int) ($propInspector->hwndEditValue ?? 0);
            if ($hPropEdit !== 0 && $hFocus === $hPropEdit) {
                $btnApply = (int) ($propInspector->cmdApply ?? 0);
                if ($btnApply !== 0) {
                    $this->ide->commandRouter->handleCommand($btnApply, 0);
                }
                return;
            }
        }

        // 4. FireGem Studio MDI Child Prompt Input -> Send (Shift+Enter inserts newline; Enter sends)
        $fireGem = $this->ide->fireGem ?? null;
        if ($fireGem !== null && method_exists($fireGem, 'getWindow')) {
            $fgWin = $fireGem->getWindow();
            if ($fgWin !== null && method_exists($fgWin, 'getChatInputHwnd')) {
                $hPrompt = (int) $fgWin->getChatInputHwnd();
                if ($hPrompt !== 0 && $hFocus === $hPrompt) {
                    $shiftDown = (((int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x10) & 0x8000) !== 0);
                    if (!$shiftDown && method_exists($fireGem, 'triggerChatSend')) {
                        $fireGem->triggerChatSend();
                    }
                    return;
                }
            }
        }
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
            if ($pPt !== 0) {
                AvisCore::free($pPt);
            }
            if ($pRect !== 0) {
AvisCore::free($pRect);
}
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