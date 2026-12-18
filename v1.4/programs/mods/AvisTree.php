<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWinCtrl.php';

/**
 * CVBPHP v1.4 — Everyday Win32 TreeView Class Mod
 * Wraps: avis_tree.dll
 */
final class AvisTree
{
    private const DLL = 'avis_tree.dll';

    /** @var array<int, array<int, string>> */
    private static array $fallbackPaths = [];

    public static function create(int $parent, int $id, int $x, int $y, int $w, int $h): int
    {
        $hTree = AvisCore::invoke(self::DLL, 'AvisTree_CreateA', $parent, $id, $x, $y, $w, $h);
        if ($hTree !== 0) {
            return $hTree;
        }
        $hFallback = AvisWinCtrl::createControl($parent, 'LISTBOX', $id, '', $x, $y, $w, $h, 0x00200001 | 0x00100000);
        self::$fallbackPaths[$hFallback] = [];
        return $hFallback;
    }

    public static function clear(int $hTree): void
    {
        if ($hTree === 0) {
            return;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            self::$fallbackPaths[$hTree] = [];
            AvisWinCtrl::clearItems($hTree);
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisTree_Clear', $hTree);
        if ($rc === false) {
            AvisWinCtrl::clearItems($hTree);
        }
    }

    public static function addRoot(int $hTree, string $label, string $tag = ''): int
    {
        if ($hTree === 0) {
            return 0;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            $idx = AvisWinCtrl::addItem($hTree, '[+] ' . $label);
            self::$fallbackPaths[$hTree][$idx] = $tag;
            return $idx + 1;
        }
        $node = AvisCore::call(self::DLL, 'AvisTree_AddRootA', $hTree, $label, $tag);
        return $node !== false ? (int) $node : 0;
    }

    public static function addChild(int $hTree, int $parentNode, string $label, string $tag = ''): int
    {
        if ($hTree === 0) {
            return 0;
        }
        if (isset(self::$fallbackPaths[$hTree])) {
            $idx = AvisWinCtrl::addItem($hTree, '    ' . $label);
            self::$fallbackPaths[$hTree][$idx] = $tag;
            return $idx + 1;
        }
        $node = AvisCore::call(self::DLL, 'AvisTree_AddChildA', $hTree, $parentNode, $label, $tag);
        return $node !== false ? (int) $node : 0;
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
        $buf = AvisCore::alloc(1024);
        if ($buf === 0) {
            return '';
        }
        try {
            $rc = AvisCore::call(self::DLL, 'AvisTree_GetSelectedTagA', $hTree, $buf, 1024);
            return ($rc !== false && (int) $rc > 0) ? AvisCore::readUtf8($buf, 1024) : '';
        } finally {
            AvisCore::free($buf);
        }
    }
}
