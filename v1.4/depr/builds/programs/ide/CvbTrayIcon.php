<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbContextMenu.php';

/**
 * CVBPHP v1.4 — Context Menu Controller for the Existing AvisTray Icon
 * Location: programs\ide\CvbTrayIcon.php
 */
final class CvbTrayIcon
{
    public const CTX_TRAY_RESTORE    = 4701;
    public const CTX_TRAY_RUN        = 4702;
    public const CTX_TRAY_SAVE       = 4703;
    public const CTX_TRAY_WEBVIEW    = 4704;
    public const CTX_TRAY_ARRANGE    = 4705;
    public const CTX_TRAY_MIN_TRAY   = 4706;
    public const CTX_TRAY_EXIT       = 4707;
    public const CTX_TRAY_OPEN_DIR   = 4708;
    public const CTX_TRAY_SYMBROWSER = 4709;
    public const CTX_TRAY_FIREGEM    = 4710;

    private const AVIS_TRAY_UID = 101; // Matches AvisTray::$trayId = 101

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
            ->addItem(self::CTX_TRAY_WEBVIEW, 'Open Dark-Com Browser')
            ->addItem(self::CTX_TRAY_ARRANGE, 'Arrange Studio Windows')
            ->addItem(self::CTX_TRAY_OPEN_DIR, 'Open Programs Folder')
            ->addSeparator()
            ->addItem(self::CTX_TRAY_SYMBROWSER, 'Symbol Browser (MDI)')
            ->addItem(self::CTX_TRAY_FIREGEM, 'FireGem Studio (MDI)')
            ->addSeparator()
            ->addItem(self::CTX_TRAY_EXIT, 'Exit CVBPHP Studio');

        return $menu->showAtCursor($owner);
    }

    private function isCursorOverAvisTrayIcon(): bool
    {
        $pt = AvisCore::alloc(8);
        AvisCore::call('user32.dll', 'GetCursorPos', $pt);
        $cx = AvisCore::readI32($pt, 0);
        $cy = AvisCore::readI32($pt, 4);
        AvisCore::free($pt);

        /* NOTIFYICONIDENTIFIER (40 bytes on x64) + RECT (16 bytes) */
        $nii = AvisCore::alloc(40);
        AvisCore::writeI32($nii, 0, 40);
        AvisCore::writeI64($nii, 8, $this->hwndFrame);
        AvisCore::writeI32($nii, 16, self::AVIS_TRAY_UID);

        $rc = AvisCore::alloc(16);
        $hr = (int) AvisCore::call('shell32.dll', 'Shell_NotifyIconGetRect', $nii, $rc);

        $hit = false;
        if ($hr === 0) {
            $left   = AvisCore::readI32($rc, 0);
            $top    = AvisCore::readI32($rc, 4);
            $right  = AvisCore::readI32($rc, 8);
            $bottom = AvisCore::readI32($rc, 12);
            $hit    = ($cx >= $left && $cx <= $right && $cy >= $top && $cy <= $bottom);
        }

        AvisCore::free($rc);
        AvisCore::free($nii);

        return $hit;
    }
}
