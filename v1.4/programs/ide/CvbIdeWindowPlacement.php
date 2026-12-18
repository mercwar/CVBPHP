<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — Main MDI Frame Size, Position & State Persistence via Windows Registry (AvisCore)
 * Location : C:\Mercwar-AI\CVBPHP\v1.4\programs\ide\CvbIdeWindowPlacement.php
 */
final class CvbIdeWindowPlacement
{
    private const HKEY_CURRENT_USER = -2147483647; // 0x80000001
    private const KEY_READ          = 0x20019;
    private const KEY_WRITE         = 0x20006;
    private const REG_BINARY        = 3;

    private const SUBKEY            = 'Software\\Mercwar-AI\\CVBPHP\\v1.4\\WindowState';
    private const VALUE_NAME        = 'MainMdiPlacement';
    private const SIZEOF_WP         = 44;

    public static function restore(int $hwndFrame): bool
    {
        if ($hwndFrame === 0) {
            return false;
        }

        $hKeyOut = AvisCore::alloc(8);
        $rc = (int) AvisCore::call(
            'advapi32.dll',
            'RegOpenKeyExA',
            self::HKEY_CURRENT_USER,
            self::SUBKEY,
            0,
            self::KEY_READ,
            $hKeyOut
        );

        $hKey = AvisCore::readI64($hKeyOut, 0);
        AvisCore::free($hKeyOut);

        if ($rc !== 0 || $hKey === 0) {
            return false;
        }

        $wpBuf   = AvisCore::alloc(self::SIZEOF_WP);
        $sizeBuf = AvisCore::alloc(8);
        AvisCore::writeI32($sizeBuf, 0, self::SIZEOF_WP);

        $qRc = (int) AvisCore::call(
            'advapi32.dll',
            'RegQueryValueExA',
            $hKey,
            self::VALUE_NAME,
            0,
            0,
            $wpBuf,
            $sizeBuf
        );

        $readBytes = AvisCore::readI32($sizeBuf, 0);
        AvisCore::free($sizeBuf);
        AvisCore::call('advapi32.dll', 'RegCloseKey', $hKey);

        $applied = false;
        if ($qRc === 0 && $readBytes === self::SIZEOF_WP && AvisCore::readI32($wpBuf, 0) === self::SIZEOF_WP) {
            if (AvisCore::readI32($wpBuf, 8) === 2) {
                AvisCore::writeI32($wpBuf, 8, 1);
            }
            $applied = ((int) AvisCore::call('user32.dll', 'SetWindowPlacement', $hwndFrame, $wpBuf) !== 0);
        }

        AvisCore::free($wpBuf);
        return $applied;
    }

    public static function save(int $hwndFrame): bool
    {
        if ($hwndFrame === 0) {
            return false;
        }

        $wpBuf = AvisCore::alloc(self::SIZEOF_WP);
        AvisCore::writeI32($wpBuf, 0, self::SIZEOF_WP);

        if ((int) AvisCore::call('user32.dll', 'GetWindowPlacement', $hwndFrame, $wpBuf) === 0) {
            AvisCore::free($wpBuf);
            return false;
        }

        $hKeyOut = AvisCore::alloc(8);
        $rc = (int) AvisCore::call(
            'advapi32.dll',
            'RegCreateKeyExA',
            self::HKEY_CURRENT_USER,
            self::SUBKEY,
            0,
            0,
            0,
            self::KEY_WRITE,
            0,
            $hKeyOut,
            0
        );

        $hKey = AvisCore::readI64($hKeyOut, 0);
        AvisCore::free($hKeyOut);

        if ($rc !== 0 || $hKey === 0) {
            AvisCore::free($wpBuf);
            return false;
        }

        $setRc = (int) AvisCore::call(
            'advapi32.dll',
            'RegSetValueExA',
            $hKey,
            self::VALUE_NAME,
            0,
            self::REG_BINARY,
            $wpBuf,
            self::SIZEOF_WP
        );

        AvisCore::call('advapi32.dll', 'RegCloseKey', $hKey);
        AvisCore::free($wpBuf);

        return ($setRc === 0);
    }
}
