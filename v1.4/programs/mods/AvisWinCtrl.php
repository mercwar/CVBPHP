<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday Win32 Window, MDI & Control Class Mod
 * Wraps: avis_winctrl.dll (avis_winctrl.h)
 */
final class AvisWinCtrl
{
    private const DLL = 'avis_winctrl.dll';

    public static function init(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_Init') !== 0;
    }

    public static function createWindow(
        string $title,
        int $x = 100,
        int $y = 100,
        int $w = 800,
        int $h = 600,
        int $parent = 0,
        int $id = 0,
        int $style = 0x10CF0000,
        int $exStyle = 0
    ): int {
        return AvisCore::invoke(self::DLL, 'AvisWinCtrl_CreateWindowA', $parent, $id, $title, $x, $y, $w, $h, $style, $exStyle);
    }

    public static function createControl(
        int $parent,
        string $type,
        int $id,
        string $text,
        int $x,
        int $y,
        int $w,
        int $h,
        int $extraStyle = 0
    ): int {
        return AvisCore::invoke(self::DLL, 'AvisWinCtrl_CreateControlA', $parent, $type, $id, $text, $x, $y, $w, $h, $extraStyle);
    }

    public static function createMdiFrame(string $title, int $x = 60, int $y = 40, int $w = 1280, int $h = 800, int $hMenu = 0, bool $dark = true): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_CreateMdiFrameA', $title, $x, $y, $w, $h, $hMenu, $dark ? 1 : 0);
    }

    public static function createMdiClient(int $hMdiFrame, int $hWindowSubMenu = 0, int $firstChildId = 5000, int $x = 0, int $y = 0, int $w = 1260, int $h = 740): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_CreateMdiClient', $hMdiFrame, $hWindowSubMenu, $firstChildId, $x, $y, $w, $h);
    }

    public static function createMdiChild(int $hMdiClient, string $title, int $x = 20, int $y = 20, int $w = 640, int $h = 480, bool $dark = true): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_CreateMdiChildA', $hMdiClient, $title, $x, $y, $w, $h, $dark ? 1 : 0);
    }

    public static function mdiCascade(int $hMdiClient): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_MdiCascade', $hMdiClient);
    }

    public static function mdiTile(int $hMdiClient, bool $horizontal = false): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_MdiTile', $hMdiClient, $horizontal ? 1 : 0);
    }

    public static function mdiGetActive(int $hMdiClient): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_MdiGetActive', $hMdiClient);
    }

    public static function mdiActivate(int $hMdiClient, int $hMdiChild): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_MdiActivate', $hMdiClient, $hMdiChild);
    }

    public static function mdiCloseChild(int $hMdiClient, int $hMdiChild): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_MdiCloseChild', $hMdiClient, $hMdiChild);
    }

    public static function destroy(int $hWnd): bool
    {
        return $hWnd !== 0 && (int) AvisCore::call(self::DLL, 'AvisWinCtrl_Destroy', $hWnd) !== 0;
    }

    public static function setBounds(int $hWnd, int $x, int $y, int $w, int $h): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_SetBounds', $hWnd, $x, $y, $w, $h) !== 0;
    }

    public static function show(int $hWnd, int $showCmd = 5): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_Show', $hWnd, $showCmd) !== 0;
    }

    public static function enable(int $hWnd, bool $enabled = true): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_Enable', $hWnd, $enabled ? 1 : 0) !== 0;
    }

    public static function setFocus(int $hWnd): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_SetFocus', $hWnd) !== 0;
    }

    public static function setText(int $hWnd, string $text): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_SetTextA', $hWnd, $text) !== 0;
    }

    public static function getText(int $hWnd, int $maxBytes = 32768): string
    {
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $len = (int) AvisCore::call(self::DLL, 'AvisWinCtrl_GetTextA', $hWnd, $buf, $maxBytes);
            return $len > 0 ? AvisCore::readUtf8($buf, $maxBytes) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function addItem(int $hCtrl, string $item): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_AddItemA', $hCtrl, $item);
    }

    public static function clearItems(int $hCtrl): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_ClearItems', $hCtrl);
    }

    public static function getSelIndex(int $hCtrl): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_GetSelIndex', $hCtrl);
    }

    public static function setSelIndex(int $hCtrl, int $index): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_SetSelIndex', $hCtrl, $index);
    }

    public static function getChecked(int $hCtrl): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_GetChecked', $hCtrl) !== 0;
    }

    public static function setChecked(int $hCtrl, bool $checked): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_SetChecked', $hCtrl, $checked ? 1 : 0);
    }

    public static function setProgress(int $hCtrl, int $pos, int $min = 0, int $max = 100): void
    {
        AvisCore::call(self::DLL, 'AvisWinCtrl_SetProgress', $hCtrl, $pos, $min, $max);
    }

    public static function listViewAddCol(int $hListView, int $colIndex, string $title, int $width = 140): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_ListViewAddColA', $hListView, $colIndex, $title, $width);
    }

    /**
     * @param string[] $cells
     */
    public static function listViewAddRow(int $hListView, array $cells): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_ListViewAddRowA', $hListView, implode('|', $cells));
    }

    /**
     * @param int[] $rightEdges
     */
    public static function statusBarSetParts(int $hStatusBar, array $rightEdges): bool
    {
        $count = count($rightEdges);
        $ptr   = AvisCore::alloc($count * 4);
        if ($ptr === 0) {
            return false;
        }
        try {
            foreach ($rightEdges as $i => $edge) {
                AvisCore::writeI32($ptr, $i * 4, $edge);
            }
            return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_StatusBarSetParts', $hStatusBar, $count, $ptr) !== 0;
        } finally {
            AvisCore::free($ptr);
        }
    }

    public static function statusBarSetText(int $hStatusBar, int $partIndex, string $text): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_StatusBarSetTextA', $hStatusBar, $partIndex, $text) !== 0;
    }

    public static function pumpMessages(int $hMdiClient = 0, int $maxMessages = 64): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisWinCtrl_PumpMessages', $hMdiClient, $maxMessages);
    }

    /**
     * @return array{ctrlId: int, notifyCode: int}|null
     */
    public static function popCommand(int $hWnd): ?array
    {
        $ptr = AvisCore::alloc(8);
        if ($ptr === 0) {
            return null;
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, 'AvisWinCtrl_PopLastCommand', $hWnd, $ptr, $ptr + 4);
            if ($ok === 0) {
                return null;
            }
            return [
                'ctrlId'     => AvisCore::readI32($ptr, 0),
                'notifyCode' => AvisCore::readI32($ptr, 4),
            ];
        } finally {
            AvisCore::free($ptr);
        }
    }
}
