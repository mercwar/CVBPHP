<?php
declare(strict_types=1);

class CvbWin32PaintRouter
{
    public const WM_PAINT          = 0x000F;
    public const WM_ERASEBKGND     = 0x0014;
    public const WM_CTLCOLORSTATIC = 0x0138;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;
    private int $lastFrameW = -1;
    private int $lastFrameH = -1;

    public function __construct(CvbWin32Bridge $bridge, CvbWindowDragSizer $dragSizer)
    {
        $this->bridge    = $bridge;
        $this->dragSizer = $dragSizer;
    }

    public function enforceSidebarAndMdiClip(object $form, int $hwndFrame, int $hwndClient, int $rectPtr): void
    {
        if ($hwndFrame === 0) {
            return;
        }

        $frameStyle = $this->bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndFrame, -16));
        if (($frameStyle & 0x02000000) === 0) {
            $this->bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndFrame, -16, $frameStyle | 0x02000000));
        }

        if ($hwndClient !== 0) {
            $clientStyle = $this->bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndClient, -16));
            if (($clientStyle & 0x06000000) !== 0x06000000) {
                $this->bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndClient, -16, $clientStyle | 0x06000000));
            }
        }

        if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            [$cw, $ch] = $this->dragSizer->readClientSize($hwndFrame, $rectPtr);
            if ($cw > 0 && $ch > 0 && ($cw !== $this->lastFrameW || $ch !== $this->lastFrameH)) {
                $this->lastFrameW = $cw;
                $this->lastFrameH = $ch;
                $form->tabSidebar->layout($cw, $ch);
                if ($hwndClient !== 0) {
                    $sbRightW = ($form->tabSidebar->activeMask !== 0)
                        ? (int) ($form->tabSidebar->sidebarWidth ?? 295)
                        : (int) ($form->tabSidebar->tabWidth ?? 34);
                    $this->bridge->callWin32('user32.dll', 'MoveWindow', array($hwndClient, 0, 0, max(200, $cw - $sbRightW), $ch, 1));
                }
            }
            if ($form->tabSidebar->hTab !== 0) {
                $this->bridge->callWin32('user32.dll', 'ShowWindow', array($form->tabSidebar->hTab, 5));
            }
        }
    }

    public function handlePaintOrErase(
        object $form,
        int $hwndFrame,
        int $hwndClient,
        int $msgHwnd,
        int $uMsg,
        int $wParam,
        int $psPtr,
        int $rectPtr
    ): bool {
        if ($uMsg === self::WM_ERASEBKGND && $wParam !== 0) {
            if ($hwndClient !== 0 && $msgHwnd === $hwndClient) {
                $this->fillSurface($hwndClient, $wParam, $rectPtr, 0x332720);
                return true;
            }
            if ($hwndFrame !== 0 && $msgHwnd === $hwndFrame) {
                $this->fillSurface($hwndFrame, $wParam, $rectPtr, 0x261E18);
                return true;
            }
        }
        return false;
    }

    public function invalidateSidebarLabels(object $form): void
    {
        if (!isset($form->tabSidebar) || !($form->tabSidebar instanceof CvbTabDockSidebar)) {
            return;
        }
        if ($form->tabSidebar->hTab !== 0) {
            $this->bridge->callWin32('user32.dll', 'ShowWindow', array($form->tabSidebar->hTab, 5));
            $this->bridge->callWin32('user32.dll', 'SetWindowPos', array($form->tabSidebar->hTab, 0, 0, 0, 0, 0, 0x0013));
            $this->bridge->callWin32('user32.dll', 'InvalidateRect', array($form->tabSidebar->hTab, 0, 1));
        }
        foreach ($form->tabSidebar->panels as $idx => $panel) {
            if (($form->tabSidebar->activeMask & (1 << $idx)) !== 0 && $panel->hHeader !== 0) {
                $this->bridge->callWin32('user32.dll', 'ShowWindow', array($panel->hHeader, 5));
                $this->bridge->callWin32('user32.dll', 'InvalidateRect', array($panel->hHeader, 0, 1));
            }
        }
    }

    public function handleFormPaint(object $form, int $psPtr, int $rectPtr): void
    {
    }

    private function fillSurface(int $hwnd, int $hdc, int $rectPtr, int $colorRef): void
    {
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($rectPtr, 16));
        $this->bridge->callWin32('user32.dll', 'GetClientRect', array($hwnd, $rectPtr));
        $hBrush = $this->bridge->callWin32('gdi32.dll', 'CreateSolidBrush', array($colorRef));
        if ($hBrush !== 0) {
            $this->bridge->callWin32('user32.dll', 'FillRect', array($hdc, $rectPtr, $hBrush));
            $this->bridge->callWin32('gdi32.dll', 'DeleteObject', array($hBrush));
        }
    }
}
