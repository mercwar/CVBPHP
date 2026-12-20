<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisWin32.php';
require_once __DIR__ . '/AvisIcon.php';

/**
 * CVBPHP v1.4 — Win32 System Tray Icon & Context Menu Mod
 * Uses: AvisWin32 (shell32.dll + user32.dll, no PHP FFI required)
 * Location: programs\mods\AvisTray.php
 */
final class AvisTray
{
    public const WM_TRAYICON       = 0x0401; // WM_USER + 1
    private const NIM_ADD          = 0x00000000;
    private const NIM_DELETE       = 0x00000002;
    private const NIF_MESSAGE      = 0x00000001;
    private const NIF_ICON         = 0x00000002;
    private const NIF_TIP          = 0x00000004;

    private const MF_STRING        = 0x00000000;
    private const MF_SEPARATOR     = 0x00000800;
    private const TPM_RIGHTBUTTON  = 0x0002;
    private const TPM_RETURNCMD    = 0x0100;

    public const CMD_SHOW          = 9001;
    public const CMD_HIDE          = 9002;
    public const CMD_RUN           = 9003;
    public const CMD_OPEN_DIR      = 9004;
    public const CMD_EXIT          = 9005;

    private static int $ownerHwnd = 0;
    private static int $trayId    = 101;
    private static bool $active   = false;

    /**
     * Packs a 64-bit Windows NOTIFYICONDATAA structure (168 bytes).
     */
    private static function buildNotifyIconData(int $hWnd, int $uID, int $uFlags, int $uCallbackMsg, int $hIcon, string $tip): string
    {
        $szTip = str_pad(substr($tip, 0, 127), 128, "\x00");
        // x64 layout:
        // cbSize (4) + pad (4) + hWnd (8) + uID (4) + uFlags (4) + uCallbackMessage (4) + pad (4) + hIcon (8) + szTip (128) = 168 bytes
        return pack(
            'VVQVVVVQa128',
            168,
            0,
            $hWnd,
            $uID,
            $uFlags,
            $uCallbackMsg,
            0,
            $hIcon,
            $szTip
        );
    }

    /**
     * Adds the CVBPHP icon to the Windows system tray.
     */
    public static function create(int $frameHwnd, string $icoPath, string $tooltip = 'CVBPHP IDE v1.4'): int
    {
        if ($frameHwnd === 0) {
            return 0;
        }

        $hIcon = AvisIcon::loadValidHicon($icoPath, 16);
        if ($hIcon === 0) {
            return 0;
        }

        $nid = self::buildNotifyIconData(
            $frameHwnd,
            self::$trayId,
            self::NIF_MESSAGE | self::NIF_ICON | self::NIF_TIP,
            self::WM_TRAYICON,
            $hIcon,
            $tooltip
        );

        self::$ownerHwnd = $frameHwnd;
        self::$active    = ((int) AvisWin32::Shell_NotifyIconA(self::NIM_ADD, $nid) !== 0);

        return self::$active ? $frameHwnd : 0;
    }


    /**
     * Opens the native Win32 popup menu at the current cursor position and executes the chosen action.
     * Returns the selected command ID or 0.
     */
    public static function showContextMenu(int $frameHwnd): int
    {
        if ($frameHwnd === 0) {
            return 0;
        }

        $hMenu = (int) AvisWin32::CreatePopupMenu();
        if ($hMenu === 0) {
            return 0;
        }

        AvisWin32::AppendMenuA($hMenu, self::MF_STRING, self::CMD_SHOW,     'Show CVBPHP IDE');
        AvisWin32::AppendMenuA($hMenu, self::MF_STRING, self::CMD_HIDE,     'Minimize to Tray');
        AvisWin32::AppendMenuA($hMenu, self::MF_SEPARATOR, 0, '');
        AvisWin32::AppendMenuA($hMenu, self::MF_STRING, self::CMD_RUN,      'Run / Preview Project');
        AvisWin32::AppendMenuA($hMenu, self::MF_STRING, self::CMD_OPEN_DIR, 'Open Programs Folder');
        AvisWin32::AppendMenuA($hMenu, self::MF_SEPARATOR, 0, '');
        AvisWin32::AppendMenuA($hMenu, self::MF_STRING, self::CMD_EXIT,     'Exit CVBPHP');

        $ptBuf = pack('ll', 0, 0);
        AvisWin32::GetCursorPos($ptBuf);
        $pt = unpack('lx/ly', $ptBuf);

        AvisWin32::SetForegroundWindow($frameHwnd);

        $cmd = (int) AvisWin32::TrackPopupMenu(
            $hMenu,
            self::TPM_RIGHTBUTTON | self::TPM_RETURNCMD,
            (int) ($pt['x'] ?? 0),
            (int) ($pt['y'] ?? 0),
            0,
            $frameHwnd,
            0
        );

        AvisWin32::PostMessageA($frameHwnd, 0x0000, 0, 0); // WM_NULL
        AvisWin32::DestroyMenu($hMenu);

        if ($cmd === self::CMD_SHOW) {
            AvisWin32::ShowWindow($frameHwnd, 9); // SW_RESTORE
            AvisWin32::SetForegroundWindow($frameHwnd);
        } elseif ($cmd === self::CMD_HIDE) {
            AvisWin32::ShowWindow($frameHwnd, 0); // SW_HIDE
        } elseif ($cmd === self::CMD_EXIT) {
            self::remove();
            AvisWin32::PostMessageA($frameHwnd, 0x0010, 0, 0); // WM_CLOSE
        }

        return $cmd;
    }

    /**
     * Removes the icon from the system tray on shutdown.
     */
    public static function remove(): void
    {
        if (!self::$active || self::$ownerHwnd === 0) {
            return;
        }

        $nid = self::buildNotifyIconData(self::$ownerHwnd, self::$trayId, 0, 0, 0, '');
        AvisWin32::Shell_NotifyIconA(self::NIM_DELETE, $nid);
        self::$active = false;
    }
}
