<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Main MDI Frame Window, Icon/Tray, Canvas & Layout Manager
 * Location: programs\ide\CvbIdeFrameManager.php
 */
final class CvbIdeFrameManager
{
    private CvbMdiIde $ide;

    public int $hwndFrame = 0;
    public int $hMenuBar  = 0;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function createAndShow(): ?array
    {
        AvisIcon::setAppUserModelId('Mercwar.CVBPHP.IDE.v14');

        // Load saved window position & maximized state from Windows Registry
        $winState = AvisRegState::loadWindowPlacement('MainFrame', 20, 10, 1480, 910);

        $this->hwndFrame = AvisWinCtrl::createMdiFrame(
            'CVBPHP v1.4 — Visual Studio IDE for AVIS',
            (int) $winState['x'],
            (int) $winState['y'],
            (int) $winState['w'],
            (int) $winState['h'],
            0,
            true
        );

        if ($this->hwndFrame === 0) {
            AvisBox::show('IDE Boot Error', 'AvisWinCtrl::createMdiFrame returned 0.');
            return null;
        }

        // Ensure resizable thick border (0x00040000) + Minimize (0x00020000) + Maximize (0x00010000)
        $curStyle = (int) AvisWin32::GetWindowLongPtrA($this->hwndFrame, -16);
        $newStyle = $curStyle | 0x00040000 | 0x00020000 | 0x00010000;
        if ($newStyle !== $curStyle) {
            AvisWin32::SetWindowLongPtrA($this->hwndFrame, -16, $newStyle);
            AvisWin32::SetWindowPos($this->hwndFrame, 0, 0, 0, 0, 0, 0x0027);
        }

        AvisTracker::bind('CVB_MDI_FRAME', $this->hwndFrame);

        $icoPath = AvisIcon::syncFromAssets($this->ide->rootDir);
        AvisIcon::ApplyAppIcon($this->hwndFrame, $icoPath);

        $hwndTray = AvisTray::create($this->hwndFrame, $icoPath, 'CVBPHP IDE v1.4');
        if ($hwndTray !== 0) {
            AvisTracker::bind('CVB_TRAY_SINK', $hwndTray);
        }

        $this->hMenuBar = CvbIdeMenuBuilder::buildAndAttach($this->hwndFrame);
        $this->ide->docks->build($this->hwndFrame);
        $this->setMdiCanvasBlack();
        $this->ide->children->spawnAll($this->ide->docks->hwndMdiClient, $this->ide->codeBuffer);
        $this->ide->explorer->attachTree($this->ide->docks->hwndTree);

        return $winState;
    }

    public function showInitialState(bool $maximized): void
    {
        // Show maximized (3) if saved as maximized, else normal (5)
        $showCmd = $maximized ? 3 : 5;
        AvisWinCtrl::show($this->hwndFrame, $showCmd);

        $this->syncMdiCanvasLayout();
        AvisWinCtrl::mdiTile($this->ide->docks->hwndMdiClient, false);
        $this->forceRepaintAll();
    }

    public function syncMdiCanvasLayout(): void
    {
        if ($this->hwndFrame === 0) {
            return;
        }

        $this->ide->docks->resize($this->hwndFrame);
        $this->setMdiCanvasBlack();
        AvisWinCtrl::mdiTile($this->ide->docks->hwndMdiClient, false);
        $this->ide->children->resize();
        $this->forceRepaintAll();
    }

    /**
     * Sets the MDI client canvas background brush to solid black (#000000) and repaints it.
     */
    public function setMdiCanvasBlack(): void
    {
        $hMdi = (int) ($this->ide->docks->hwndMdiClient ?? 0);
        if ($hMdi === 0) {
            return;
        }

        $hBlackBrush = (int) AvisWin32::CreateSolidBrush(0x000000);
        if ($hBlackBrush !== 0 && method_exists(AvisWin32::class, 'SetClassLongPtrA')) {
            AvisWin32::SetClassLongPtrA($hMdi, -10, $hBlackBrush);
        }

        if (method_exists(AvisWin32::class, 'RedrawWindow')) {
            AvisWin32::RedrawWindow($hMdi, 0, 0, 0x0085);
        } else {
            AvisWin32::InvalidateRect($hMdi, 0, true);
        }
    }

    public function forceRepaintAll(): void
    {
        $handles = array_merge(
            [$this->hwndFrame, $this->ide->docks->hwndMdiClient, $this->ide->docks->hwndTree],
            $this->ide->children->getWindowHandles()
        );
        foreach ($handles as $h) {
            if ($h !== 0) {
                AvisWin32::InvalidateRect($h, 0, 1);
                AvisWin32::UpdateWindow($h);
            }
        }
        if ($this->hwndFrame !== 0 && $this->hMenuBar !== 0) {
            AvisMenu::redrawBar($this->hwndFrame);
        }
    }

    public function cleanup(): void
    {
        AvisTray::remove();

        if ($this->hMenuBar !== 0) {
            AvisMenu::destroy($this->hMenuBar);
            $this->hMenuBar = 0;
        }
    }
}
