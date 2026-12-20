<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Win32 Control Builder & Responsive Layout Engine for WebView2 MDI Child
 * Location: programs\ide\CvbIdeWebViewLayout.php
 */
final class CvbIdeWebViewLayout
{
    private int $lastCw = -1;
    private int $lastCh = -1;

    public function resetCache(): void
    {
        $this->lastCw = -1;
        $this->lastCh = -1;
    }
    public function buildControls(CvbIdeWebViewChild $host, CvbIdeWebViewTabs $tabs, int $mdiWebView): void
    {
        $clip = 0x04000000; // WS_CLIPSIBLINGS

        // Row 1 (Y = 4): Native AvisTab Control + New Tab (+) + Close Tab (x) + New Window
        $tabs->initControl($mdiWebView, 4, 4, 650, 24);
        $host->hwndBtnNewTab   = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_NEW_TAB, '+ Tab', 658, 4, 48, 24, $clip);
        $host->hwndBtnCloseTab = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_CLOSE_TAB, 'x', 710, 4, 24, 24, $clip);
        $host->hwndBtnNewWin   = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_NEW_WINDOW, 'New Win', 738, 4, 68, 24, $clip);

        // Row 2 (Y = 32): Back, Forward, Reload, Home, Set Home, Address Dropdown ComboBox, Go, + Bookmark
        $host->hwndBtnBack    = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_BACK, '<', 4, 32, 26, 24, $clip);
        $host->hwndBtnForward = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_FORWARD, '>', 32, 32, 26, 24, $clip);
        $host->hwndBtnReload  = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_RELOAD, 'Reload', 62, 32, 52, 24, $clip);
        $host->hwndBtnHome    = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_HOME, 'Home', 118, 32, 48, 24, $clip);
        $host->hwndBtnSetHome = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_SET_HOME, 'SetHome', 170, 32, 62, 24, $clip);
        $host->hwndBtnGo      = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_WV2_GO, 'Go', 660, 32, 38, 24, $clip);
        $host->hwndBtnAddBm   = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_ADD_BOOKMARK, '+ Bookmark', 702, 32, 78, 24, $clip);

        // Create COMBOBOX directly with CBS_DROPDOWN (0x0002) so text input is enabled
        // WS_CHILD (0x40000000) | WS_VISIBLE (0x10000000) | WS_CLIPSIBLINGS (0x04000000) | WS_VSCROLL (0x00200000) | CBS_AUTOHSCROLL (0x0040) | CBS_DROPDOWN (0x0002)
                // Create COMBOBOX directly via AvisDll::invokeExport (unlimited args) with CBS_DROPDOWN (0x0002)
        // WS_CHILD (0x40000000) | WS_VISIBLE (0x10000000) | WS_CLIPSIBLINGS (0x04000000) | WS_VSCROLL (0x00200000) | CBS_AUTOHSCROLL (0x0040) | CBS_DROPDOWN (0x0002)
                // Create COMBOBOX directly via AvisDll_CallProc (6 args, bypasses 10-arg cap) with CBS_DROPDOWN (0x0002)
        // WS_CHILD (0x40000000) | WS_VISIBLE (0x10000000) | WS_CLIPSIBLINGS (0x04000000) | WS_VSCROLL (0x00200000) | CBS_AUTOHSCROLL (0x0040) | CBS_DROPDOWN (0x0002)
        $comboStyle = 0x54200042;
        $fnCreate   = (int) AvisCore::call('avis_dll.dll', 'AvisDll_Resolve', 'user32.dll', 'CreateWindowExA');
        if ($fnCreate !== 0) {
            $argvPtr = (int) AvisCore::call('avis_dll.dll', 'AvisDll_Alloc', 12 * 8);
            $clsPtr  = (int) AvisCore::call('avis_dll.dll', 'AvisDll_Utf8Alloc', 'COMBOBOX');
            $txtPtr  = (int) AvisCore::call('avis_dll.dll', 'AvisDll_Utf8Alloc', '');
            if ($argvPtr !== 0 && $clsPtr !== 0 && $txtPtr !== 0) {
                $args12 = array(
                    0,
                    $clsPtr,
                    $txtPtr,
                    $comboStyle,
                    236,
                    32,
                    420,
                    220,
                    $mdiWebView,
                    CvbIdeWebViewChild::COMBO_WV2_URL,
                    0,
                    0,
                );
                foreach ($args12 as $idx => $val) {
                    AvisCore::call('avis_dll.dll', 'AvisDll_WriteI64', $argvPtr, $idx * 8, $val);
                }
                $host->hwndComboUrl = (int) AvisCore::call('avis_dll.dll', 'AvisDll_CallProc', $fnCreate, 12, $argvPtr);
            }
            if ($txtPtr !== 0) {
                AvisCore::call('avis_dll.dll', 'AvisDll_FreeMem', $txtPtr);
            }
            if ($clsPtr !== 0) {
                AvisCore::call('avis_dll.dll', 'AvisDll_FreeMem', $clsPtr);
            }
            if ($argvPtr !== 0) {
                AvisCore::call('avis_dll.dll', 'AvisDll_FreeMem', $argvPtr);
            }
        }

        if ($host->hwndComboUrl !== 0 && $host->hwndBtnGo !== 0) {
            $hFont = (int) AvisWin32::SendMessageA($host->hwndBtnGo, 0x0031, 0, 0); // WM_GETFONT
            if ($hFont !== 0) {
                AvisWin32::SendMessageA($host->hwndComboUrl, 0x0030, $hFont, 1); // WM_SETFONT
            }
        }



        // Row 3 (Y = 60): Bookmarks Strip
        for ($i = 0; $i < CvbIdeWebViewChild::MAX_BM_BUTTONS; $i++) {
            $hBm = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_BM_BASE + $i, '', 4 + ($i * 86), 60, 84, 22, $clip);
            $host->bmButtons[$i] = $hBm;
        }
        $host->hwndBtnBmMenu = AvisWinCtrl::createControl($mdiWebView, 'BUTTON', CvbIdeWebViewChild::BTN_BM_MENU, 'Bookmarks...', 700, 60, 86, 22, $clip);
    }

    public function resize(CvbIdeWebViewChild $host, CvbIdeWebViewTabs $tabs, CvbBrowserProfile $profile, bool $force = false): void
    {
        if ($host->mdiWebView === 0 || (int) AvisWin32::IsWindow($host->mdiWebView) === 0) {
            return;
        }
        if (CvbIdeMdiChildren::isMinimized($host->mdiWebView)) {
            return;
        }

        $rc = CvbIdeMdiChildren::getChildClientSize($host->mdiWebView);
        $cw = $rc['cw'];
        $ch = $rc['ch'];

        if ($cw < 240 || $ch < 140) {
            return;
        }
        if (!$force && $cw === $this->lastCw && $ch === $this->lastCh) {
            return;
        }

        $this->lastCw = $cw;
        $this->lastCh = $ch;

        $pad = 4;
        $gap = 4;

        // Row 1: Native AvisTab Strip + Action Buttons (Y = 4, H = 24)
        $actionW   = 48 + $gap + 24 + $gap + 68;
        $tabStripW = max(140, $cw - ($pad * 2) - $actionW - $gap);
        $tabs->resizeControl($pad, 4, $tabStripW, 24);

        $curX = $pad + $tabStripW + $gap;
        if ($host->hwndBtnNewTab !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnNewTab, $curX, 4, 48, 24);
            $curX += 48 + $gap;
        }
        if ($host->hwndBtnCloseTab !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnCloseTab, $curX, 4, 24, 24);
        }
        if ($host->hwndBtnNewWin !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnNewWin, $cw - $pad - 68, 4, 68, 24);
        }

        // Row 2: Navigation & Address Dropdown Bar (Y = 32, H = 24)
        $xBack    = $pad;
        $xFwd     = $xBack + 26 + 2;
        $xRel     = $xFwd + 26 + $gap;
        $xHome    = $xRel + 52 + $gap;
        $xSetHome = $xHome + 48 + $gap;
        $xCombo   = $xSetHome + 62 + $gap;

        $xAddBm   = $cw - $pad - 78;
        $xGo      = $xAddBm - $gap - 38;
        $wCombo   = max(80, $xGo - $xCombo - $gap);

        if ($host->hwndBtnBack !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnBack, $xBack, 32, 26, 24);
        }
        if ($host->hwndBtnForward !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnForward, $xFwd, 32, 26, 24);
        }
        if ($host->hwndBtnReload !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnReload, $xRel, 32, 52, 24);
        }
        if ($host->hwndBtnHome !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnHome, $xHome, 32, 48, 24);
        }
        if ($host->hwndBtnSetHome !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnSetHome, $xSetHome, 32, 62, 24);
        }
        if ($host->hwndComboUrl !== 0) {
            AvisWinCtrl::setBounds($host->hwndComboUrl, $xCombo, 32, $wCombo, 220);
        }
        if ($host->hwndBtnGo !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnGo, $xGo, 32, 38, 24);
        }
        if ($host->hwndBtnAddBm !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnAddBm, $xAddBm, 32, 78, 24);
        }

        // Row 3: Bookmarks Bar (Y = 60, H = 22)
        $bookmarks = $profile->getBookmarks();
        $bmAvailW  = max(100, $cw - ($pad * 2) - 86 - $gap);
        $bmX       = $pad;

        for ($i = 0; $i < CvbIdeWebViewChild::MAX_BM_BUTTONS; $i++) {
            $hBm = $host->bmButtons[$i] ?? 0;
            if ($hBm === 0) {
                continue;
            }
            if (isset($bookmarks[$i]) && ($bmX + 86) <= ($pad + $bmAvailW)) {
                AvisWinCtrl::show($hBm, 5);
                AvisWinCtrl::setBounds($hBm, $bmX, 60, 86, 22);
                $bmX += 86 + $gap;
            } else {
                AvisWinCtrl::show($hBm, 0);
            }
        }
        if ($host->hwndBtnBmMenu !== 0) {
            AvisWinCtrl::setBounds($host->hwndBtnBmMenu, $cw - $pad - 86, 60, 86, 22);
        }

        // Row 4: WebView2 Browser Canvas (Y = 86)
        $viewY = 86;
        if ($host->hWv2View !== 0 && method_exists(AvisWv2::class, 'resizeHead')) {
            $viewW = max(160, $cw - ($pad * 2));
            $viewH = max(100, $ch - $viewY - $pad);
            AvisWv2::resizeHead($host->hWv2View, $pad, $viewY, $viewW, $viewH);
        }

        AvisWin32::InvalidateRect($host->mdiWebView, 0, true);
    }
}
