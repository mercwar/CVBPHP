<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisWin32.php';

/**
 * CVBPHP v1.4 — Windows Registry Window Placement & Layout Persistence Mod
 * Stores placement under HKCU\Software\Mercwar\CVBPHP\v1.4\WindowState
 * Location: programs\mods\AvisRegState.php
 */
final class AvisRegState
{
    private const REG_BASE_KEY = 'HKCU\\Software\\Mercwar\\CVBPHP\\v1.4\\WindowState';
    private const GWL_STYLE    = -16;
    private const WS_MAXIMIZE  = 0x01000000;
    private const WS_MINIMIZE  = 0x20000000;

    /**
     * Reads saved window bounds and maximized flag from the Windows Registry,
     * falling back to safe defaults clamped to the current desktop.
     */
    public static function loadWindowPlacement(
        string $windowName = 'MainFrame',
        int $defaultX = 20,
        int $defaultY = 10,
        int $defaultW = 1480,
        int $defaultH = 910
    ): array {
        $key = self::REG_BASE_KEY . '\\' . $windowName;
        $out = array();
        @exec('reg query "' . $key . '" 2>nul', $out, $code);

        $state = array(
            'x'         => $defaultX,
            'y'         => $defaultY,
            'w'         => $defaultW,
            'h'         => $defaultH,
            'maximized' => false,
        );

        if ($code === 0 && !empty($out)) {
            foreach ($out as $line) {
                if (preg_match('/^\s*(Left|Top|Width|Height|Maximized)\s+REG_DWORD\s+0x([0-9a-fA-F]+)/i', $line, $m)) {
                    $name = strtolower($m[1]);
                    $val  = (int) hexdec($m[2]);

                    // Convert 32-bit unsigned DWORD back to signed int for negative multi-monitor coords
                    if ($val >= 0x80000000) {
                        $val -= 0x100000000;
                    }

                    if ($name === 'left') {
                        $state['x'] = $val;
                    } elseif ($name === 'top') {
                        $state['y'] = $val;
                    } elseif ($name === 'width' && $val >= 480) {
                        $state['w'] = $val;
                    } elseif ($name === 'height' && $val >= 320) {
                        $state['h'] = $val;
                    } elseif ($name === 'maximized') {
                        $state['maximized'] = ($val === 1);
                    }
                }
            }
        }

        // Clamp bounds so the title bar is always visible on screen
        $scrW = (int) AvisWin32::GetSystemMetrics(0); // SM_CXSCREEN
        $scrH = (int) AvisWin32::GetSystemMetrics(1); // SM_CYSCREEN
        if ($scrW > 0 && $scrH > 0) {
            if ($state['w'] > $scrW) {
                $state['w'] = $scrW;
            }
            if ($state['h'] > $scrH) {
                $state['h'] = $scrH;
            }
            if ($state['x'] < -50 || $state['x'] > ($scrW - 120)) {
                $state['x'] = 20;
            }
            if ($state['y'] < 0 || $state['y'] > ($scrH - 80)) {
                $state['y'] = 10;
            }
        }

        return $state;
    }

    /**
     * Queries current window rect + maximized state from Win32 and writes it to the Registry.
     * If maximized, preserves the last normal (restored) bounds while setting Maximized=1.
     */
    public static function saveWindowPlacement(
        int $hWnd,
        string $windowName = 'MainFrame',
        ?array $lastNormalRect = null
    ): void {
        if ($hWnd === 0) {
            return;
        }

        $style       = (int) AvisWin32::GetWindowLongPtrA($hWnd, self::GWL_STYLE);
        $isMaximized = (($style & self::WS_MAXIMIZE) !== 0);
        $isMinimized = (($style & self::WS_MINIMIZE) !== 0);

        $rect = self::getWindowRect($hWnd);
        if ($isMaximized || $isMinimized) {
            if ($lastNormalRect !== null) {
                $rect = $lastNormalRect;
            } else {
                $prev = self::loadWindowPlacement($windowName);
                $rect = array(
                    'x' => $prev['x'],
                    'y' => $prev['y'],
                    'w' => $prev['w'],
                    'h' => $prev['h'],
                );
            }
        }

        $key = self::REG_BASE_KEY . '\\' . $windowName;
        $maxVal = $isMaximized ? 1 : 0;

        $cmds = array(
            'reg add "' . $key . '" /v Left /t REG_DWORD /d ' . ((int) $rect['x']) . ' /f >nul 2>&1',
            'reg add "' . $key . '" /v Top /t REG_DWORD /d ' . ((int) $rect['y']) . ' /f >nul 2>&1',
            'reg add "' . $key . '" /v Width /t REG_DWORD /d ' . max(480, (int) $rect['w']) . ' /f >nul 2>&1',
            'reg add "' . $key . '" /v Height /t REG_DWORD /d ' . max(320, (int) $rect['h']) . ' /f >nul 2>&1',
            'reg add "' . $key . '" /v Maximized /t REG_DWORD /d ' . $maxVal . ' /f >nul 2>&1',
        );

        @exec(implode(' & ', $cmds));
    }

    /**
     * Returns ['x', 'y', 'w', 'h'] for $hWnd using GetWindowRect.
     */
    public static function getWindowRect(int $hWnd): array
    {
        $buf = pack('llll', 0, 0, 0, 0);
        AvisWin32::GetWindowRect($hWnd, $buf);
        $r = unpack('lleft/ltop/lright/lbottom', $buf);

        $left   = (int) ($r['left'] ?? 20);
        $top    = (int) ($r['top'] ?? 10);
        $right  = (int) ($r['right'] ?? 1500);
        $bottom = (int) ($r['bottom'] ?? 920);

        return array(
            'x' => $left,
            'y' => $top,
            'w' => max(320, $right - $left),
            'h' => max(240, $bottom - $top),
        );
    }

    /**
     * Returns ['cw', 'ch'] client-area size for $hWnd using GetClientRect.
     */
    public static function getClientSize(int $hWnd): array
    {
        $buf = pack('llll', 0, 0, 0, 0);
        AvisWin32::GetClientRect($hWnd, $buf);
        $r = unpack('lleft/ltop/lright/lbottom', $buf);

        return array(
            'cw' => max(0, (int) ($r['right'] ?? 0) - (int) ($r['left'] ?? 0)),
            'ch' => max(0, (int) ($r['bottom'] ?? 0) - (int) ($r['top'] ?? 0)),
        );
    }
}
