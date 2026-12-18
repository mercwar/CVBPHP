<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWinCtrl.php';
require_once __DIR__ . '/AvisBox.php';

/**
 * CVBPHP v1.4 — Everyday Win32 Tab Control Class Mod
 * Wraps: avis_tab.dll
 */
final class AvisTab
{
    private const DLL = 'avis_tab.dll';

    public static function create(int $parent, int $id, int $x, int $y, int $w, int $h): int
    {
        $hTab = AvisCore::invoke(self::DLL, 'AvisTab_CreateA', $parent, $id, $x, $y, $w, $h);
        if ($hTab !== 0) {
            return $hTab;
        }
        return AvisWinCtrl::createControl($parent, 'SysTabControl32', $id, '', $x, $y, $w, $h, 0);
    }

    public static function addTab(int $hTab, int $index, string $title): void
    {
        if ($hTab === 0) {
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTab_AddTabA', $hTab, $index, $title);
        if ($rc === false) {
            AvisWinCtrl::addItem($hTab, $title);
        }
    }

    public static function getSelected(int $hTab): int
    {
        if ($hTab === 0) {
            return 0;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTab_GetSelected', $hTab);
        if ($rc !== false) {
            return (int) $rc;
        }
        return (int) AvisWin32::SendMessageA($hTab, 0x130B, 0, 0); // TCM_GETCURSEL
    }

    public static function setSelected(int $hTab, int $index): void
    {
        if ($hTab === 0) {
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTab_SetSelected', $hTab, $index);
        if ($rc === false) {
            AvisWin32::SendMessageA($hTab, 0x130C, $index, 0); // TCM_SETCURSEL
        }
    }
}
