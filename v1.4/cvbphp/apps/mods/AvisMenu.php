<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Native Win32 Menu Bar & Popup Menu Class Mod
 * Wraps: avis_menu.dll (avis_menu.h)
 */
final class AvisMenu
{
    private const DLL = 'avis_menu.dll';

    public static function init(): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisMenu_Init') !== 0;
    }

    public static function createBar(): int
    {
        self::init();
        return (int) AvisCore::call(self::DLL, 'AvisMenu_CreateBar');
    }

    public static function createPopup(): int
    {
        self::init();
        return (int) AvisCore::call(self::DLL, 'AvisMenu_CreatePopup');
    }

    public static function destroy(int $hMenu): bool
    {
        return $hMenu !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_Destroy', $hMenu) !== 0;
    }

    public static function addItem(int $hMenu, int $itemId, string $label, int $flags = 0): bool
    {
        return $hMenu !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_AppendItemA', $hMenu, $itemId, $label, $flags) !== 0;
    }

    public static function addSubMenu(int $hMenu, int $hSubMenu, string $label): bool
    {
        return ($hMenu !== 0 && $hSubMenu !== 0)
            && (int) AvisCore::call(self::DLL, 'AvisMenu_AppendSubMenuA', $hMenu, $hSubMenu, $label) !== 0;
    }

    public static function addSeparator(int $hMenu): bool
    {
        return $hMenu !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_AppendSeparator', $hMenu) !== 0;
    }

    public static function attachToWindow(int $hWnd, int $hMenuBar): bool
    {
        return ($hWnd !== 0 && $hMenuBar !== 0)
            && (int) AvisCore::call(self::DLL, 'AvisMenu_AttachToWindow', $hWnd, $hMenuBar) !== 0;
    }

    public static function redrawBar(int $hWnd): bool
    {
        return $hWnd !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_RedrawBar', $hWnd) !== 0;
    }

    public static function setEnabled(int $hMenu, int $itemId, bool $enabled): bool
    {
        return $hMenu !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_SetItemEnabled', $hMenu, $itemId, $enabled ? 1 : 0) !== 0;
    }

    public static function setChecked(int $hMenu, int $itemId, bool $checked): bool
    {
        return $hMenu !== 0 && (int) AvisCore::call(self::DLL, 'AvisMenu_SetItemChecked', $hMenu, $itemId, $checked ? 1 : 0) !== 0;
    }

    public static function showContextMenu(int $hPopupMenu, int $hWnd, int $screenX, int $screenY): int
    {
        if ($hPopupMenu === 0 || $hWnd === 0) {
            return 0;
        }
        return (int) AvisCore::call(self::DLL, 'AvisMenu_ShowContextMenu', $hPopupMenu, $hWnd, $screenX, $screenY);
    }
}
