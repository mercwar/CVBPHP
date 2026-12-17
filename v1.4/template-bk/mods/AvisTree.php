<?php
class AvisTree {
    private static int $activeTreeHwnd = 0;
    private static array $trackedTrees = [];
    private static int $nodeSlotCounter = 900;
    // -------------------------------------------------------------------------
    // Core Control & Node Exports (avis_tree.dll — 8 Core Exports)
    // -------------------------------------------------------------------------
    public static function create(
    AvisFormContext $DLL,
    int $controlId,
    int $x,
    int $y,
    int $width,
    int $height,
    bool $darkTheme = true,
    ?int $parentHwnd = null
    ): int {
        $parent = $parentHwnd ?? (int)$DLL->win->hwnd;
        $darkFlag = $darkTheme ? 1 : 0;
        $hTree = (int)$DLL->exec(
        "AvisTree_CreateW($parent, $controlId, $x, $y, $width, $height, $darkFlag)"
        );
        if ($hTree !== 0) {
            self::$activeTreeHwnd = $hTree;
            self::$trackedTrees[$hTree] = [
            'hwnd' => $hTree,
            'controlId' => $controlId,
            ];
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_WINS, $controlId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW(
            $DLL,
            'CYHY TreeView Error',
            __FILE__,
            __LINE__,
            'AvisTree_CreateW() returned a null HWND.'
            );
        }
        return $hTree;
    }
    public static function clear(AvisFormContext $DLL, ?int $hTree = null): void {
        $tree = self::resolveTree($hTree);
        if ($tree !== 0) {
            $DLL->exec("AvisTree_Clear($tree)");
        }
    }
    public static function addNode(
    AvisFormContext $DLL,
    int $parentItem,
    string $label,
    string $tagPath = '',
    bool $isFolder = false,
    ?int $hTree = null
    ): int {
        $tree = self::resolveTree($hTree);
        if ($tree === 0) {
            return 0;
        }
        $eLabel = addslashes($label);
        $eTag = addslashes($tagPath);
        $folderFlag = $isFolder ? 1 : 0;
        $hItem = (int)$DLL->exec(
        "AvisTree_AddNodeW($tree, $parentItem, \"$eLabel\", \"$eTag\", $folderFlag)"
        );
        if ($hItem !== 0 && $tagPath !== '' && class_exists('AvisTracker')) {
            $slotId = self::$nodeSlotCounter++;
            AvisTracker::letEx($DLL, AvisTracker::NS_IDS, $slotId, 64);
        }
        return $hItem;
    }
    public static function expand(
    AvisFormContext $DLL,
    int $hItem,
    bool $expand = true,
    ?int $hTree = null
    ): void {
        $tree = self::resolveTree($hTree);
        if ($tree !== 0 && $hItem !== 0) {
            $flag = $expand ? 1 : 0;
            $DLL->exec("AvisTree_Expand($tree, $hItem, $flag)");
        }
    }
    public static function getSelectedItem(AvisFormContext $DLL, ?int $hTree = null): int {
        $tree = self::resolveTree($hTree);
        if ($tree === 0) {
            return 0;
        }
        return (int)$DLL->exec("AvisTree_GetSelectedItem($tree)");
    }
    public static function isItemFolder(AvisFormContext $DLL, int $hItem, ?int $hTree = null): bool {
        $tree = self::resolveTree($hTree);
        if ($tree === 0 || $hItem === 0) {
            return false;
        }
        return (int)$DLL->exec("AvisTree_IsItemFolder($tree, $hItem)") !== 0;
    }
    public static function getItemText(
    AvisFormContext $DLL,
    int $hItem,
    int $maxChars = 512,
    ?int $hTree = null
    ): string {
        $tree = self::resolveTree($hTree);
        if ($tree === 0 || $hItem === 0) {
            return '';
        }
        return (string)$DLL->exec("AvisTree_GetItemTextW($tree, $hItem, $maxChars)");
    }
    public static function getItemTag(
    AvisFormContext $DLL,
    int $hItem,
    int $maxChars = 2048,
    ?int $hTree = null
    ): string {
        $tree = self::resolveTree($hTree);
        if ($tree === 0 || $hItem === 0) {
            return '';
        }
        return (string)$DLL->exec("AvisTree_GetItemTagW($tree, $hItem, $maxChars)");
    }
    public static function setActiveTree(int $hTree): void {
        self::$activeTreeHwnd = $hTree;
    }
    public static function getActiveTree(): int {
        return self::$activeTreeHwnd;
    }
    public static function resolveTree(?int $hTree): int {
        if ($hTree !== null && $hTree !== 0) {
            return $hTree;
        }
        return self::$activeTreeHwnd;
    }
}
