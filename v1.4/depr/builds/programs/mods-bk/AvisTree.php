<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWinCtrl.php';

/**
 * CVBPHP v1.4 — Everyday Win32 TreeView Class Mod
 * Wraps: avis_tree.dll (avis_tree.h)
 */
final class AvisTree
{
    private const DLL = 'avis_tree.dll';

    /** @var array<int, array<int, string>> */
    private static array $fallbackPaths = array();

    public static function create(int $parent, int $id, int $x, int $y, int $w, int $h, int $darkTheme = 1): int
    {
        $hTree = AvisCore::invoke(self::DLL, 'AvisTree_CreateA', $parent, $id, $x, $y, $w, $h, $darkTheme);
        if ($hTree !== 0) {
            return $hTree;
        }
        $hFallback = AvisWinCtrl::createControl($parent, 'LISTBOX', $id, '', $x, $y, $w, $h, 0x00200001 | 0x00100000);
        self::$fallbackPaths[$hFallback] = array();
        return $hFallback;
    }

    public static function resize(int $hTree, int $x, int $y, int $w, int $h): void
    {
        if ($hTree === 0) {
            return;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            AvisWinCtrl::setBounds($hTree, $x, $y, $w, $h);
            return;
        }
        AvisWinCtrl::setBounds($hTree, $x, $y, $w, $h);
    }

    public static function clear(int $hTree): void
    {
        if ($hTree === 0) {
            return;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            self::$fallbackPaths[$hTree] = array();
            AvisWinCtrl::clearItems($hTree);
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTree_Clear', $hTree);
        if ($rc === false) {
            AvisWinCtrl::clearItems($hTree);
        }
    }

    public static function loadSpec(int $hTree, string $pipeSpec): int
    {
        if ($hTree === 0 || $pipeSpec === '') {
            return 0;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            AvisWinCtrl::clearItems($hTree);
            self::$fallbackPaths[$hTree] = array();
            $count = 0;
            foreach (explode("\n", str_replace("\r\n", "\n", trim($pipeSpec))) as $line) {
                $parts = explode('|', $line);
                if (count($parts) >= 3) {
                    $indent = ($parts[0] === '') ? '[+] ' : '    ';
                    $idx = AvisWinCtrl::addItem($hTree, $indent . $parts[1]);
                    self::$fallbackPaths[$hTree][$idx] = $parts[2];
                    $count++;
                }
            }
            return $count;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTree_LoadSpecA', $hTree, $pipeSpec);
        return $rc !== false ? (int) $rc : 0;
    }

    public static function expand(int $hTree, int $hItem, int $expand = 1): void
    {
        if ($hTree === 0 || $hItem === 0 || isset(self::$fallbackPaths[$hTree])) {
            return;
        }
        AvisCore::call(self::DLL, 'AvisTree_Expand', $hTree, $hItem, $expand);
    }

    public static function addRoot(int $hTree, string $label, string $tag = '', int $isFolder = 1): int
    {
        if ($hTree === 0) {
            return 0;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            $idx = AvisWinCtrl::addItem($hTree, '[+] ' . $label);
            self::$fallbackPaths[$hTree][$idx] = $tag;
            return $idx + 1;
        }
        return (int) AvisCore::invoke(self::DLL, 'AvisTree_AddNodeA', $hTree, 0, $label, $tag, $isFolder);
    }

    public static function addChild(int $hTree, int $parentNode, string $label, string $tag = '', int $isFolder = 0): int
    {
        if ($hTree === 0) {
            return 0;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            $idx = AvisWinCtrl::addItem($hTree, '    ' . $label);
            self::$fallbackPaths[$hTree][$idx] = $tag;
            return $idx + 1;
        }
        return (int) AvisCore::invoke(self::DLL, 'AvisTree_AddNodeA', $hTree, $parentNode, $label, $tag, $isFolder);
    }

    public static function getSelectedTag(int $hTree): string
    {
        if ($hTree === 0) {
            return '';
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            $idx = AvisWinCtrl::getSelIndex($hTree);
            return self::$fallbackPaths[$hTree][$idx] ?? '';
        }
        $hItem = (int) AvisCore::invoke(self::DLL, 'AvisTree_GetSelectedItem', $hTree);
        if ($hItem === 0) {
            return '';
        }
        $buf = AvisCore::alloc(1024);
        if ($buf === 0) {
            return '';
        }
        try {
            $rc = AvisCore::call(self::DLL, 'AvisTree_GetItemTagA', $hTree, $hItem, $buf, 1024);
            return ($rc !== false && (int) $rc > 0) ? AvisCore::readUtf8($buf, 1024) : '';
        } finally {
            AvisCore::free($buf);
        }
    }
}
