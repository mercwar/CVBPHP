<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Win32 Message Pump, Resize Tracker & Registry Placement Persistence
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

        $clientSz = AvisRegState::getClientSize($hwndFrame);
        $lastCw   = (int) $clientSz['cw'];
        $lastCh   = (int) $clientSz['ch'];

        while ((int) AvisWin32::IsWindow($hwndFrame) !== 0) {
            if (AvisWinCtrl::pumpMessages($this->ide->docks->hwndMdiClient, 64) < 0) {
                break;
            }

            // Detect live maximize / restore / border resize and stretch MDI canvas + docks
            $curClient = AvisRegState::getClientSize($hwndFrame);
            if ($curClient['cw'] > 0 && $curClient['ch'] > 0 && ($curClient['cw'] !== $lastCw || $curClient['ch'] !== $lastCh)) {
                $lastCw = (int) $curClient['cw'];
                $lastCh = (int) $curClient['ch'];

                $this->ide->frameManager->syncMdiCanvasLayout();
                AvisWinCtrl::mdiTile($this->ide->docks->hwndMdiClient, false);
                $this->ide->frameManager->forceRepaintAll();
            }

            // Continuously track normal (non-maximized, non-minimized) window bounds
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
}
