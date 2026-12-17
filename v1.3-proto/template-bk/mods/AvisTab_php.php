<?php
class AvisTab {
    private static int $tabCtrlHwnd = 0;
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
        $hTab = (int)$DLL->exec(
        "AvisTab_CreateW($parent, $controlId, $x, $y, $width, $height, $darkFlag)"
        );
        if ($hTab !== 0) {
            self::$tabCtrlHwnd = $hTab;
            AvisTracker::letEx($DLL, AvisTracker::NS_WINS, $controlId, 32);
        }
        return $hTab;
    }
    public static function getTabControlHwnd(): int {
        return self::$tabCtrlHwnd;
    }
    public static function addTab(
    AvisFormContext $DLL,
    string $title,
    string $filePath,
    int $editorHwnd = 0,
    ?int $tabCtrlHwnd = null
    ): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $escapedTitle = addslashes($title);
        $escapedPath = addslashes($filePath);
        $index = (int)$DLL->exec(
        "AvisTab_AddTabW($hTab, \"$escapedTitle\", \"$escapedPath\", $editorHwnd)"
        );
        if ($index >= 0) {
            AvisTracker::registerTab($DLL, $hTab, $index, $editorHwnd, $filePath, $title);
        }
        return $index;
    }
    /**
    * Opens a tracked root object directly as a tab in the tab control and selects it.
    */
    public static function openTrackedRootAsTab(
    AvisFormContext $DLL,
    int $slotId = 1,
    int $editorHwnd = 0,
    ?int $tabCtrlHwnd = null
    ): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $trackedRoot = AvisTracker::getTrackedRoot($slotId) ?? AvisTracker::createTrackedRoot($DLL, $slotId);
        $rootPath = $trackedRoot['workDir'] ?: $trackedRoot['rootDir'];
        $tabTitle = 'Root #' . $slotId . ' [' . basename($rootPath) . ']';
        $existingIndex = self::findByPath($DLL, $rootPath, $hTab);
        if ($existingIndex >= 0) {
            self::setCurSel($DLL, $existingIndex, $hTab);
            return $existingIndex;
        }
        $newIndex = self::addTab($DLL, $tabTitle, $rootPath, $editorHwnd, $hTab);
        if ($newIndex >= 0) {
            self::setCurSel($DLL, $newIndex, $hTab);
        }
        return $newIndex;
    }
    /**
    * Opens any tracked handle/object entry from AvisTracker::getAllTrackedHandles() as a tab.
    */
    public static function openTrackedEntryAsTab(
    AvisFormContext $DLL,
    string $trackerKey,
    string $title,
    string $pathOrTag,
    int $editorHwnd = 0,
    ?int $tabCtrlHwnd = null
    ): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $existingIndex = self::findByPath($DLL, $pathOrTag, $hTab);
        if ($existingIndex >= 0) {
            self::setCurSel($DLL, $existingIndex, $hTab);
            return $existingIndex;
        }
        $newIndex = self::addTab($DLL, $title, $pathOrTag, $editorHwnd, $hTab);
        if ($newIndex >= 0) {
            self::setCurSel($DLL, $newIndex, $hTab);
        }
        return $newIndex;
    }
    public static function findByPath(AvisFormContext $DLL, string $filePath, ?int $tabCtrlHwnd = null): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $escapedPath = addslashes($filePath);
        return (int)$DLL->exec("AvisTab_FindByPathW($hTab, \"$escapedPath\")");
    }
    public static function getCount(AvisFormContext $DLL, ?int $tabCtrlHwnd = null): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        return (int)$DLL->exec("AvisTab_GetCount($hTab)");
    }
    public static function getCurSel(AvisFormContext $DLL, ?int $tabCtrlHwnd = null): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        return (int)$DLL->exec("AvisTab_GetCurSel($hTab)");
    }
    public static function setCurSel(AvisFormContext $DLL, int $index, ?int $tabCtrlHwnd = null): void {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $DLL->exec("AvisTab_SetCurSel($hTab, $index)");
    }
    public static function getTabPath(
    AvisFormContext $DLL,
    int $index,
    int $maxChars = 1024,
    ?int $tabCtrlHwnd = null
    ): string {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        return (string)$DLL->exec("AvisTab_GetTabPathW($hTab, $index, $maxChars)");
    }
    public static function getTabEditor(AvisFormContext $DLL, int $index, ?int $tabCtrlHwnd = null): int {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        return (int)$DLL->exec("AvisTab_GetTabEditor($hTab, $index)");
    }
    public static function setTabTitle(
    AvisFormContext $DLL,
    int $index,
    string $title,
    ?int $tabCtrlHwnd = null
    ): void {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $escapedTitle = addslashes($title);
        $DLL->exec("AvisTab_SetTabTitleW($hTab, $index, \"$escapedTitle\")");
    }
    public static function removeTab(AvisFormContext $DLL, int $index, ?int $tabCtrlHwnd = null): bool {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        AvisTracker::closeTab($DLL, $hTab, $index);
        return (int)$DLL->exec("AvisTab_RemoveTab($hTab, $index)") !== 0;
    }
    public static function clearAll(AvisFormContext $DLL, ?int $tabCtrlHwnd = null): void {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $count = self::getCount($DLL, $hTab);
        for ($i = $count - 1;
        $i >= 0;
        $i--) {
            AvisTracker::closeTab($DLL, $hTab, $i);
        }
        $DLL->exec("AvisTab_ClearAll($hTab)");
    }
    public static function closeOthers(AvisFormContext $DLL, int $keepIndex, ?int $tabCtrlHwnd = null): void {
        $hTab = $tabCtrlHwnd ?? self::$tabCtrlHwnd;
        $count = self::getCount($DLL, $hTab);
        for ($i = $count - 1;
        $i >= 0;
        $i--) {
            if ($i !== $keepIndex) {
                AvisTracker::closeTab($DLL, $hTab, $i);
            }
        }
        $DLL->exec("AvisTab_CloseOthers($hTab, $keepIndex)");
    }
}
