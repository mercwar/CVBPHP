<?php
declare(strict_types=1);

class CvbWin32CommandRouter
{
    public const WM_SIZE             = 0x0005;
    public const WM_WINDOWPOSCHANGED = 0x0047;
    public const WM_NCLBUTTONDOWN    = 0x00A1;
    public const WM_LBUTTONDOWN      = 0x0201;
    public const WM_MDITILE          = 0x0226;
    public const WM_MDICASCADE       = 0x0227;
    public const WM_MDIICONARRANGE   = 0x0228;

    public const SCI_UNDO            = 2176;
    public const SCI_REDO            = 2011;
    public const SCI_CUT             = 2177;
    public const SCI_COPY            = 2178;
    public const SCI_PASTE           = 2179;
    public const SCI_CLEAR           = 2180;
    public const SCI_SELECTALL       = 2013;

    public const WM_CUT              = 0x0300;
    public const WM_COPY             = 0x0301;
    public const WM_PASTE            = 0x0302;
    public const WM_CLEAR            = 0x0303;
    public const WM_UNDO             = 0x0304;
    public const EM_SETSEL           = 0x00B1;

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

    public function handleCommand(
        object $form,
        int $hwndFrame,
        int $hwndClient,
        int $cmdId,
        int $rectPtr,
        int $ptPtr
    ): ?bool {
        if ($cmdId <= 0) {
            return null;
        }

        // 1. Tree Context Menu Commands (9000..9499)
        if ($cmdId >= 9000 && $cmdId <= 9499 && class_exists('CvbTreeCommandHandlers')) {
            $panel = CvbWin32NotifyRouter::$lastContextPanel ?? ($form->tabSidebar->panels[0] ?? null);
            $node  = CvbWin32NotifyRouter::$lastContextNode ?? ($panel ? $panel->getSelectedNode() : null);
            if ($panel !== null) {
                CvbTreeCommandHandlers::execute($form, $panel, $node, $cmdId);
                return true;
            }
        }

        // 2. File Save / Snapshot / Exit
        if ($cmdId === 1003) {
            if (class_exists('CvbMenuFileNav')) {
                CvbMenuFileNav::saveActiveScintillaWindow($form, false);
            }
            return true;
        }
        if ($cmdId === 1005) {
            if (class_exists('CvbProjectSession')) {
                CvbProjectSession::saveFullSnapshot($form);
            }
            return true;
        }
        if ($cmdId === 1006) {
            if (class_exists('CvbProjectSession')) {
                CvbProjectSession::saveFullSnapshot($form);
            }
            return !$this->hitRouter->requestFormClose($form, $hwndFrame, 0);
        }

        // 3. Edit Menu Commands (Undo, Redo, Cut, Copy, Paste, Delete, Select All)
        if ($cmdId >= 2001 && $cmdId <= 2007) {
            $this->dispatchEditCommand($hwndClient, $cmdId);
            return true;
        }

        // 4. MDI Window Arrangement Commands
        if ($cmdId === 4001 && $hwndClient !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDICASCADE, 0, 0));
            return true;
        }
        if ($cmdId === 4002 && $hwndClient !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDITILE, 1, 0));
            return true;
        }
        if ($cmdId === 4003 && $hwndClient !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDITILE, 0, 0));
            return true;
        }
        if ($cmdId === 4004 && $hwndClient !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIICONARRANGE, 0, 0));
            return true;
        }
        if ($cmdId === 5506) {
            CvbWebBrowserWindow::openBrowserMdi($form, 'https://google.com');
            return true;
        }

        if ($cmdId === 5504 || $cmdId === 5505) {
            $appMap = array(
                5504 => 'fire-gem.avis',
                5505 => 'symBrowser.avis',
            );
            $avisFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'apps' . DIRECTORY_SEPARATOR . $appMap[$cmdId];
            $this->bridge->callWin32('shell32.dll', 'ShellExecuteA', array(
                $hwndFrame,
                'open',
                $avisFile,
                '',
                dirname($avisFile),
                1,
            ));
            return true;
        }
	






        // 5. All other Menu Bar & Control Command IDs
        $this->hitRouter->dispatchCommandId($form, $cmdId);
        return true;
    }

    public function handleRuntimeChildChrome(
        object $form,
        int $hwndClient,
        int $msgHwnd,
        int $uMsg,
        int $wParam,
        int $ptX,
        int $ptY,
        int $msgPtr,
        int $rectPtr,
        int $ptPtr
    ): bool {
        if (!isset($form->runtimeChildWindows[$msgHwnd])) {
            return false;
        }

        $runWin = $form->runtimeChildWindows[$msgHwnd];

        if ($uMsg === self::WM_NCLBUTTONDOWN || $uMsg === self::WM_LBUTTONDOWN) {
            $hit = ($uMsg === self::WM_NCLBUTTONDOWN)
                ? ($wParam & 0xFFFF)
                : $this->hitRouter->detectFrameHitZone($runWin->hwnd, $ptX, $ptY, $rectPtr);

            if ($hit === CvbWin32HitRouter::HTCLOSE) {
                $runWin->saveCookie();
                unset($form->runtimeChildWindows[$msgHwnd]);
                $this->bridge->callWin32('user32.dll', 'DestroyWindow', array($runWin->hwnd));
                $runWin->hwnd = 0;
                CvbWindowBrowser::refreshIcons($this->bridge);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTMAXBUTTON) {
                $this->bridge->toggleMdiChildMaximize($hwndClient, $runWin->hwnd);
                $this->syncRuntimeChildInnerViews($runWin, $rectPtr);
                return true;
            }
            if ($hit === CvbWin32HitRouter::HTCAPTION || ($hit >= CvbWin32HitRouter::HTLEFT && $hit <= CvbWin32HitRouter::HTBOTTOMRIGHT)) {
                if ($this->bridge->callWin32('user32.dll', 'IsZoomed', array($runWin->hwnd)) === 0) {
                    $this->hitRouter->applyResizeCursorForHit($hit);
                    $this->dragSizer->dragOrSizeWindow($runWin, $runWin->hwnd, $hit, $rectPtr, $ptPtr, $msgPtr, $runWin->name, 180, 120);
                    $this->syncRuntimeChildInnerViews($runWin, $rectPtr);
                    $this->bridge->callWin32('user32.dll', 'InvalidateRect', array($runWin->hwnd, 0, 1));
                }
                return true;
            }
        }

        if (in_array($uMsg, array(self::WM_SIZE, self::WM_WINDOWPOSCHANGED), true)) {
            $this->syncRuntimeChildInnerViews($runWin, $rectPtr);
        }

        return false;
    }

    public function syncRuntimeChildInnerViews(object $runWin, int $rectPtr): void
    {
        if (isset($runWin->hwndEditor) && (int) $runWin->hwndEditor !== 0) {
            CvbCodeEditorWindow::syncEditorToChildSize($this->bridge, (int) $runWin->hwnd, (int) $runWin->hwndEditor, $rectPtr);
        } elseif (CvbWindowBrowser::$hwndBrowser !== 0 && (int) $runWin->hwnd === CvbWindowBrowser::$hwndBrowser && CvbWindowBrowser::$hwndListView !== 0) {
            [$cw, $ch] = $this->dragSizer->readClientSize((int) $runWin->hwnd, $rectPtr);
            $this->bridge->callWin32('user32.dll', 'MoveWindow', array(CvbWindowBrowser::$hwndListView, 0, 0, max(160, $cw), max(120, $ch), 1));
        }
    }

    private function dispatchEditCommand(int $hwndClient, int $cmdId): void
    {
        // 1. Check active MDI child Scintilla editor first
        if ($hwndClient !== 0) {
            $hwndActive = $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0229, 0, 0));
            if ($hwndActive !== 0) {
                foreach (CvbWindowTracker::$windows as $meta) {
                    if ((int) $meta['hwnd'] === $hwndActive && (int) $meta['hwndEditor'] !== 0) {
                        $sciMsg = match ($cmdId) {
                            2001    => self::SCI_UNDO,
                            2002    => self::SCI_REDO,
                            2003    => self::SCI_CUT,
                            2004    => self::SCI_COPY,
                            2005    => self::SCI_PASTE,
                            2006    => self::SCI_CLEAR,
                            2007    => self::SCI_SELECTALL,
                            default => 0,
                        };
                        if ($sciMsg !== 0) {
                            $this->bridge->callWin32('user32.dll', 'SendMessageA', array((int) $meta['hwndEditor'], $sciMsg, 0, 0));
                            return;
                        }
                    }
                }
            }
        }

        // 2. Fallback to whichever Win32 EDIT / Scintilla control currently has keyboard focus
        $hwndFocus = $this->bridge->callWin32('user32.dll', 'GetFocus', array());
        if ($hwndFocus === 0) {
            return;
        }

        if ($cmdId === 2007) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndFocus, self::EM_SETSEL, 0, -1));
            return;
        }

        $wmEdit = match ($cmdId) {
            2001    => self::WM_UNDO,
            2003    => self::WM_CUT,
            2004    => self::WM_COPY,
            2005    => self::WM_PASTE,
            2006    => self::WM_CLEAR,
            default => 0,
        };
        if ($wmEdit !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hwndFocus, $wmEdit, 0, 0));
        }
    }
}
