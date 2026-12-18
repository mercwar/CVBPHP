<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbContextMenu.php';

/**
 * CVBPHP v1.4 — Context Menu Controller for the Existing AvisTray Icon
 * Location: programs\ide\CvbTrayIcon.php
 */
final class CvbTrayIcon
{
    public const CTX_TRAY_RESTORE  = 4701;
    public const CTX_TRAY_RUN      = 4702;
    public const CTX_TRAY_SAVE     = 4703;
    public const CTX_TRAY_WEBVIEW  = 4704;
    public const CTX_TRAY_ARRANGE  = 4705;
    public const CTX_TRAY_MIN_TRAY = 4706;
    public const CTX_TRAY_EXIT     = 4707;
    public const CTX_TRAY_OPEN_DIR = 4708;

    private const AVIS_TRAY_UID    = 101; // Matches AvisTray::$trayId = 101

    private int $hwndFrame = 0;

    public function attachExisting(int $hwndFrame, int $hwndTray = 0): void
    {
        $this->hwndFrame = $hwndFrame;
    }

    /**
     * Checks if the user right-clicked directly on the existing AvisTray icon (uID 101).
     */
    public function pollRightClick(bool $rButtonTriggered): bool
    {
        if (!$rButtonTriggered || $this->hwndFrame === 0) {
            return false;
        }
        return $this->isCursorOverAvisTrayIcon();
    }

    public function showContextMenu(?int $hwndOwner = null): int
    {
        $owner = ($hwndOwner !== null && $hwndOwner !== 0) ? $hwndOwner : $this->hwndFrame;
        if ($owner === 0) {
            return 0;
        }

        $isVisible = ((int) AvisCore::call('user32.dll', 'IsWindowVisible', $owner) !== 0);

        $menu = CvbContextMenu::create()
            ->addItem(self::CTX_TRAY_RESTORE, 'Show / Restore CVBPHP IDE')
            ->addItem(self::CTX_TRAY_MIN_TRAY, 'Minimize to Tray', $isVisible)
            ->addSeparator()
            ->addItem(self::CTX_TRAY_RUN, 'Run Project (F5)')
            ->addItem(self::CTX_TRAY_SAVE, 'Save Active File')
            ->addItem(self::CTX_TRAY_WEBVIEW, 'Open WebView2 Browser')
            ->addItem(self::CTX_TRAY_ARRANGE, 'Arrange Studio Windows')
            ->addItem(self::CTX_TRAY_OPEN_DIR, 'Open Programs Folder')
            ->addSeparator()
            ->addItem(self::CTX_TRAY_EXIT, 'Exit CVBPHP Studio');

        return $menu->showAtCursor($owner);
    }

    /**
     * Queries Windows Shell_NotifyIconGetRect for the exact screen bounds of AvisTray's icon (uID = 101).
     */
    private function isCursorOverAvisTrayIcon(): bool
    {
        $pPt   = AvisCore::alloc(8);
        $pId   = AvisCore::alloc(40); // x64 NOTIFYICONIDENTIFIER = 40 bytes
        $pRect = AvisCore::alloc(16); // RECT = 16 bytes

        if ($pPt === 0 || $pId === 0 || $pRect === 0) {
            if ($pPt !== 0) AvisCore::free($pPt);
            if ($pId !== 0) AvisCore::free($pId);
            if ($pRect !== 0) AvisCore::free($pRect);
            return false;
        }

        try {
            AvisCore::call('user32.dll', 'GetCursorPos', $pPt);
            $cx = (int) AvisCore::readI32($pPt, 0);
            $cy = (int) AvisCore::readI32($pPt, 4);

            // Pack x64 NOTIFYICONIDENTIFIER (40 bytes):
            // 0:  cbSize (DWORD = 40)
            // 4:  pad (4)
            // 8:  hWnd (QWORD = $this->hwndFrame)
            // 16: uID (UINT = 101)
            // 20: pad (4)
            // 24..39: GUID (16 zero bytes)
            $identBlob = pack('LLqLL', 40, 0, $this->hwndFrame, self::AVIS_TRAY_UID, 0) . str_repeat("\0", 16);
            AvisCore::call('kernel32.dll', 'RtlMoveMemory', $pId, $identBlob, 40);

            $hr = (int) AvisCore::call('shell32.dll', 'Shell_NotifyIconGetRect', $pId, $pRect);
            if ($hr === 0) { // S_OK
                $left   = (int) AvisCore::readI32($pRect, 0);
                $top    = (int) AvisCore::readI32($pRect, 4);
                $right  = (int) AvisCore::readI32($pRect, 8);
                $bottom = (int) AvisCore::readI32($pRect, 12);

                return ($cx >= $left && $cx <= $right && $cy >= $top && $cy <= $bottom);
            }

            // Fallback: check taskbar bottom-right clock/tray strip if Shell_NotifyIconGetRect fails
            $hTaskbar = (int) AvisCore::call('user32.dll', 'FindWindowA', 'Shell_TrayWnd', '');
            if ($hTaskbar !== 0) {
                AvisCore::call('user32.dll', 'GetWindowRect', $hTaskbar, $pRect);
                $left   = (int) AvisCore::readI32($pRect, 0);
                $top    = (int) AvisCore::readI32($pRect, 4);
                $right  = (int) AvisCore::readI32($pRect, 8);
                $bottom = (int) AvisCore::readI32($pRect, 12);
                $sliceL = max($left, $right - 450);

                return ($cx >= $sliceL && $cx <= $right && $cy >= $top && $cy <= $bottom);
            }

            return false;
        } finally {
            AvisCore::free($pRect);
            AvisCore::free($pId);
            AvisCore::free($pPt);
        }
    }
}
