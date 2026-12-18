<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisWin32.php';

/**
 * CVBPHP v1.4 — Silent Registry & Local State Window Placement Persistence
 * Location: programs\mods\AvisRegState.php
 */
final class AvisRegState
{
    private const REG_DLL     = 'kernelbase.dll';
    private const KEY_READ    = 0x20019;
    private const KEY_WRITE   = 0x20006;
    private const REG_DWORD   = 4;
    private const REG_SUBKEY  = 'Software\\Mercwar\\CVBPHP\\v1.4\\WindowState\\';

    private const GWL_STYLE   = -16;
    private const WS_MAXIMIZE = 0x01000000;
    private const WS_MINIMIZE = 0x20000000;

    private static function getStateFile(string $windowName): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . 'winstate_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $windowName) . '.json';
    }

    private static function openCurrentUser(int $sam): int
    {
        $out = AvisCore::alloc(8);
        $rc  = (int) AvisCore::call(self::REG_DLL, 'RegOpenCurrentUser', $sam, $out);
        $h   = (int) AvisCore::readI64($out, 0);
        AvisCore::free($out);
        return ($rc === 0) ? $h : 0;
    }

    private static function readDword(int $hKey, string $name, int $default): int
    {
        $valBuf  = AvisCore::alloc(8);
        $sizeBuf = AvisCore::alloc(8);
        AvisCore::writeI32($sizeBuf, 0, 4);

        $rc = (int) AvisCore::call(
            self::REG_DLL,
            'RegQueryValueExA',
            $hKey,
            $name,
            0,
            0,
            $valBuf,
            $sizeBuf
        );

        $val = ($rc === 0) ? (int) AvisCore::readI32($valBuf, 0) : $default;

        AvisCore::free($sizeBuf);
        AvisCore::free($valBuf);
        return $val;
    }

    private static function writeDword(int $hKey, string $name, int $value): void
    {
        $valBuf = AvisCore::alloc(8);
        AvisCore::writeI32($valBuf, 0, $value);

        AvisCore::call(
            self::REG_DLL,
            'RegSetValueExA',
            $hKey,
            $name,
            0,
            self::REG_DWORD,
            $valBuf,
            4
        );

        AvisCore::free($valBuf);
    }

    public static function loadWindowPlacement(
        string $windowName = 'MainFrame',
        int $defaultX = 20,
        int $defaultY = 10,
        int $defaultW = 1480,
        int $defaultH = 910
    ): array {
        $state = array(
            'x'         => $defaultX,
            'y'         => $defaultY,
            'w'         => $defaultW,
            'h'         => $defaultH,
            'maximized' => false,
        );

        $loaded = false;

        /* 1. Try local state JSON first (always exact, never stale) */
        $file = self::getStateFile($windowName);
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && ((int) ($data['w'] ?? 0)) >= 480 && ((int) ($data['h'] ?? 0)) >= 320) {
                $state['x']         = (int) ($data['x'] ?? $defaultX);
                $state['y']         = (int) ($data['y'] ?? $defaultY);
                $state['w']         = (int) $data['w'];
                $state['h']         = (int) $data['h'];
                $state['maximized'] = !empty($data['maximized']);
                $loaded             = true;
            }
        }

        /* 2. Fallback to HKCU Registry via kernelbase.dll (silent, no regedit.exe) */
        if (!$loaded) {
            $hUser = self::openCurrentUser(self::KEY_READ);
            if ($hUser !== 0) {
                $hKeyOut = AvisCore::alloc(8);
                $rc = (int) AvisCore::call(
                    self::REG_DLL,
                    'RegOpenKeyExA',
                    $hUser,
                    self::REG_SUBKEY . $windowName,
                    0,
                    self::KEY_READ,
                    $hKeyOut
                );
                $hKey = (int) AvisCore::readI64($hKeyOut, 0);
                AvisCore::free($hKeyOut);

                if ($rc === 0 && $hKey !== 0) {
                    $w = self::readDword($hKey, 'Width', 0);
                    $h = self::readDword($hKey, 'Height', 0);
                    if ($w >= 480 && $h >= 320) {
                        $state['x']         = self::readDword($hKey, 'Left', $defaultX);
                        $state['y']         = self::readDword($hKey, 'Top', $defaultY);
                        $state['w']         = $w;
                        $state['h']         = $h;
                        $state['maximized'] = (self::readDword($hKey, 'Maximized', 0) === 1);
                    }
                    AvisCore::call(self::REG_DLL, 'RegCloseKey', $hKey);
                }
                AvisCore::call(self::REG_DLL, 'RegCloseKey', $hUser);
            }
        }

        /* Clamp bounds so title bar stays on screen */
        $scrW = (int) AvisWin32::GetSystemMetrics(0);
        $scrH = (int) AvisWin32::GetSystemMetrics(1);
        if ($scrW > 0 && $scrH > 0) {
            if ($state['w'] > $scrW) {
                $state['w'] = $scrW;
            }
            if ($state['h'] > $scrH) {
                $state['h'] = $scrH;
            }
            if ($state['x'] < -50 || $state['x'] > ($scrW - 120)) {
                $state['x'] = $defaultX;
            }
            if ($state['y'] < 0 || $state['y'] > ($scrH - 80)) {
                $state['y'] = $defaultY;
            }
        }

        return $state;
    }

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
            if ($lastNormalRect !== null && ((int) ($lastNormalRect['w'] ?? 0)) >= 480) {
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

        $x   = (int) $rect['x'];
        $y   = (int) $rect['y'];
        $w   = max(480, (int) $rect['w']);
        $h   = max(320, (int) $rect['h']);
        $max = $isMaximized ? 1 : 0;

        /* 1. Save silently to JSON state file */
        @file_put_contents(
            self::getStateFile($windowName),
            json_encode(array('x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'maximized' => ($max === 1)))
        );

        /* 2. Mirror silently to existing HKCU Registry key via kernelbase.dll (never opens regedit.exe) */
        $hUser = self::openCurrentUser(self::KEY_WRITE);
        if ($hUser !== 0) {
            $hKeyOut = AvisCore::alloc(8);
            $rc = (int) AvisCore::call(
                self::REG_DLL,
                'RegOpenKeyExA',
                $hUser,
                self::REG_SUBKEY . $windowName,
                0,
                self::KEY_WRITE,
                $hKeyOut
            );
            $hKey = (int) AvisCore::readI64($hKeyOut, 0);
            AvisCore::free($hKeyOut);

            if ($rc === 0 && $hKey !== 0) {
                self::writeDword($hKey, 'Left', $x);
                self::writeDword($hKey, 'Top', $y);
                self::writeDword($hKey, 'Width', $w);
                self::writeDword($hKey, 'Height', $h);
                self::writeDword($hKey, 'Maximized', $max);
                AvisCore::call(self::REG_DLL, 'RegCloseKey', $hKey);
            }
            AvisCore::call(self::REG_DLL, 'RegCloseKey', $hUser);
        }
    }

    public static function getWindowRect(int $hWnd): array
    {
        $pWp = AvisCore::alloc(44);
        AvisCore::writeI32($pWp, 0, 44);
        $ok = (int) AvisCore::call('user32.dll', 'GetWindowPlacement', $hWnd, $pWp);

        $left   = (int) AvisCore::readI32($pWp, 28);
        $top    = (int) AvisCore::readI32($pWp, 32);
        $right  = (int) AvisCore::readI32($pWp, 36);
        $bottom = (int) AvisCore::readI32($pWp, 40);
        AvisCore::free($pWp);

        if ($ok === 0 || $right <= $left || $bottom <= $top) {
            return array('x' => 20, 'y' => 10, 'w' => 0, 'h' => 0);
        }

        return array(
            'x' => $left,
            'y' => $top,
            'w' => $right - $left,
            'h' => $bottom - $top,
        );
    }


    public static function getClientSize(int $hWnd): array
    {
        $pRect = AvisCore::alloc(16);
        AvisCore::call('user32.dll', 'GetClientRect', $hWnd, $pRect);

        $left   = (int) AvisCore::readI32($pRect, 0);
        $top    = (int) AvisCore::readI32($pRect, 4);
        $right  = (int) AvisCore::readI32($pRect, 8);
        $bottom = (int) AvisCore::readI32($pRect, 12);
        AvisCore::free($pRect);

        return array(
            'cw' => max(0, $right - $left),
            'ch' => max(0, $bottom - $top),
        );
    }
}
