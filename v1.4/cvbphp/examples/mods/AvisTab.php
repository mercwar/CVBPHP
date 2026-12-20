<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Native Tab Control Wrapper (avis_tab.dll)
 * Location: programs\mods\AvisTab.php
 */
final class AvisTab
{
    private const DLL = 'avis_tab.dll';

    private static function toWidePtr(string $utf8): int
    {
        $wide = iconv('UTF-8', 'UTF-16LE', $utf8 . "\0") ?: "\0\0";
        $len  = strlen($wide);
        $ptr  = AvisCore::alloc($len);
        if ($ptr !== 0) {
            if (method_exists(AvisCore::class, 'writeBytes')) {
                AvisCore::writeBytes($ptr, $wide);
            } elseif (method_exists(AvisCore::class, 'writeWide')) {
                AvisCore::writeWide($ptr, $utf8);
            }
        }
        return $ptr;
    }

    private static function readWidePtr(int $ptr, int $maxChars): string
    {
        if ($ptr === 0 || $maxChars <= 0) {
            return '';
        }
        if (method_exists(AvisCore::class, 'readWide')) {
            return (string) AvisCore::readWide($ptr, $maxChars);
        }
        if (method_exists(AvisCore::class, 'readBytes')) {
            $raw  = (string) AvisCore::readBytes($ptr, $maxChars * 2);
            $utf8 = iconv('UTF-16LE', 'UTF-8', $raw) ?: '';
            $nul  = strpos($utf8, "\0");
            return $nul !== false ? substr($utf8, 0, $nul) : $utf8;
        }
        return AvisCore::readUtf8($ptr, $maxChars * 2);
    }

    public static function createA(int $parentHwnd, int $controlId, int $x, int $y, int $width, int $height): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_CreateA', $parentHwnd, $controlId, $x, $y, $width, $height);
    }

    public static function createW(int $parentHwnd, int $controlId, int $x, int $y, int $width, int $height): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_CreateW', $parentHwnd, $controlId, $x, $y, $width, $height);
    }

    public static function destroy(int $hTab): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_Destroy', $hTab);
    }

    public static function resize(int $hTab, int $x, int $y, int $width, int $height): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_Resize', $hTab, $x, $y, $width, $height);
    }

    /**
     * @return array{x: int, y: int, w: int, h: int}
     */
    public static function getContentRect(int $hTab): array
    {
        $pX = AvisCore::alloc(8);
        $pY = AvisCore::alloc(8);
        $pW = AvisCore::alloc(8);
        $pH = AvisCore::alloc(8);

        if ($pX === 0 || $pY === 0 || $pW === 0 || $pH === 0) {
            if ($pX !== 0) AvisCore::free($pX);
            if ($pY !== 0) AvisCore::free($pY);
            if ($pW !== 0) AvisCore::free($pW);
            if ($pH !== 0) AvisCore::free($pH);
            return array('x' => 0, 'y' => 0, 'w' => 0, 'h' => 0);
        }

        try {
            AvisCore::call(self::DLL, 'AvisTab_GetContentRect', $hTab, $pX, $pY, $pW, $pH);
            return array(
                'x' => (int) AvisCore::readInt32($pX),
                'y' => (int) AvisCore::readInt32($pY),
                'w' => (int) AvisCore::readInt32($pW),
                'h' => (int) AvisCore::readInt32($pH),
            );
        } finally {
            AvisCore::free($pX);
            AvisCore::free($pY);
            AvisCore::free($pW);
            AvisCore::free($pH);
        }
    }

    public static function getCount(int $hTab): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_GetCount', $hTab);
    }

    public static function getSelected(int $hTab): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_GetSelected', $hTab);
    }

    public static function select(int $hTab, int $tabIndex): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_Select', $hTab, $tabIndex);
    }

    public static function hitTest(int $hTab, int $clientX, int $clientY): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_HitTest', $hTab, $clientX, $clientY);
    }

    public static function addTabA(int $hTab, string $utf8Title, string $utf8FilePath = '', int $hEditorWnd = 0): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_AddTabA', $hTab, $utf8Title, $utf8FilePath, $hEditorWnd);
    }

    public static function addTabW(int $hTab, string $utf8Title, string $utf8FilePath = '', int $hEditorWnd = 0): int
    {
        if (method_exists(AvisCore::class, 'writeBytes') || method_exists(AvisCore::class, 'writeWide')) {
            $pTitle = self::toWidePtr($utf8Title);
            $pPath  = self::toWidePtr($utf8FilePath);
            try {
                return (int) AvisCore::call(self::DLL, 'AvisTab_AddTabW', $hTab, $pTitle, $pPath, $hEditorWnd);
            } finally {
                if ($pTitle !== 0) AvisCore::free($pTitle);
                if ($pPath !== 0) AvisCore::free($pPath);
            }
        }
        return self::addTabA($hTab, $utf8Title, $utf8FilePath, $hEditorWnd);
    }

    public static function removeTab(int $hTab, int $tabIndex, bool $destroyChildEditor = false): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_RemoveTab', $hTab, $tabIndex, $destroyChildEditor ? 1 : 0);
    }

    public static function getChildHwnd(int $hTab, int $tabIndex): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_GetChildHwnd', $hTab, $tabIndex);
    }

    public static function setTitleA(int $hTab, int $tabIndex, string $utf8Title): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_SetTitleA', $hTab, $tabIndex, $utf8Title);
    }

    public static function setTitleW(int $hTab, int $tabIndex, string $utf8Title): int
    {
        if (method_exists(AvisCore::class, 'writeBytes') || method_exists(AvisCore::class, 'writeWide')) {
            $pTitle = self::toWidePtr($utf8Title);
            try {
                return (int) AvisCore::call(self::DLL, 'AvisTab_SetTitleW', $hTab, $tabIndex, $pTitle);
            } finally {
                if ($pTitle !== 0) AvisCore::free($pTitle);
            }
        }
        return self::setTitleA($hTab, $tabIndex, $utf8Title);
    }

    public static function getTitleA(int $hTab, int $tabIndex, int $maxBytes = 512): string
    {
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisTab_GetTitleA', $hTab, $tabIndex, $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function getTitleW(int $hTab, int $tabIndex, int $maxChars = 260): string
    {
        $buf = AvisCore::alloc($maxChars * 2);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisTab_GetTitleW', $hTab, $tabIndex, $buf, $maxChars);
            return $n > 0 ? self::readWidePtr($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function setFilePathA(int $hTab, int $tabIndex, string $utf8FilePath): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_SetFilePathA', $hTab, $tabIndex, $utf8FilePath);
    }

    public static function setFilePathW(int $hTab, int $tabIndex, string $utf8FilePath): int
    {
        if (method_exists(AvisCore::class, 'writeBytes') || method_exists(AvisCore::class, 'writeWide')) {
            $pPath = self::toWidePtr($utf8FilePath);
            try {
                return (int) AvisCore::call(self::DLL, 'AvisTab_SetFilePathW', $hTab, $tabIndex, $pPath);
            } finally {
                if ($pPath !== 0) AvisCore::free($pPath);
            }
        }
        return self::setFilePathA($hTab, $tabIndex, $utf8FilePath);
    }

    public static function getFilePathA(int $hTab, int $tabIndex, int $maxBytes = 1024): string
    {
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisTab_GetFilePathA', $hTab, $tabIndex, $buf, $maxBytes);
            return $n > 0 ? AvisCore::readUtf8($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function getFilePathW(int $hTab, int $tabIndex, int $maxChars = 520): string
    {
        $buf = AvisCore::alloc($maxChars * 2);
        if ($buf === 0) {
            return '';
        }
        try {
            $n = (int) AvisCore::call(self::DLL, 'AvisTab_GetFilePathW', $hTab, $tabIndex, $buf, $maxChars);
            return $n > 0 ? self::readWidePtr($buf, $n) : '';
        } finally {
            AvisCore::free($buf);
        }
    }

    public static function findByPathA(int $hTab, string $utf8FilePath): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_FindByPathA', $hTab, $utf8FilePath);
    }

    public static function findByPathW(int $hTab, string $utf8FilePath): int
    {
        if (method_exists(AvisCore::class, 'writeBytes') || method_exists(AvisCore::class, 'writeWide')) {
            $pPath = self::toWidePtr($utf8FilePath);
            try {
                return (int) AvisCore::call(self::DLL, 'AvisTab_FindByPathW', $hTab, $pPath);
            } finally {
                if ($pPath !== 0) AvisCore::free($pPath);
            }
        }
        return self::findByPathA($hTab, $utf8FilePath);
    }

    public static function setDirty(int $hTab, int $tabIndex, bool $isDirty): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_SetDirty', $hTab, $tabIndex, $isDirty ? 1 : 0);
    }

    public static function isDirty(int $hTab, int $tabIndex): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisTab_IsDirty', $hTab, $tabIndex) !== 0;
    }
}
