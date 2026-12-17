<?php
class AvisTracker {
    public const NS_WINS = 'MW_WINS';
    public const NS_GDI = 'MW_GDI';
    public const NS_KERN = 'MW_KERN';
    public const NS_MODS = 'MW_MODS';
    public const NS_REG = 'MW_REG';
    public const NS_IDS = 'MW_IDS';
    private static array $trackedHandles = [];
    public static function initEngine(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('InitTrackerEngine()') !== 0;
    }
    public static function shutdownEngine(AvisFormContext $DLL): void {
        self::$trackedHandles = [];
        $DLL->exec('ShutdownTrackerEngine()');
    }
    public static function isRootLinked(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisTrack_IsRootLinked()') !== 0;
    }
    public static function letEx(AvisFormContext $DLL, string $namespace, int $id, int $size): int {
        $handle = (int)$DLL->exec("_FG_LetEx($namespace, $id, $size)");
        if ($handle !== 0) {
            self::$trackedHandles[$namespace . ':' . $id] = $handle;
        }
        return $handle;
    }
    public static function getEx(AvisFormContext $DLL, string $namespace, int $id): mixed {
        return $DLL->exec("_FG_GetEx($namespace, $id)");
    }
    public static function setEx(AvisFormContext $DLL, string $namespace, int $id, mixed $sourcePtr, int $size): void {
        $DLL->exec("_FG_SetEx($namespace, $id, $sourcePtr, $size)");
    }
    public static function delEx(AvisFormContext $DLL, string $namespace, int $id): bool {
        unset(self::$trackedHandles[$namespace . ':' . $id]);
        return (int)$DLL->exec("_FG_DelEx($namespace, $id)") !== 0;
    }
    public static function letHandle(AvisFormContext $DLL, int $handle, int $size): int {
        $allocated = (int)$DLL->exec("_FG_Let($handle, $size)");
        if ($allocated !== 0) {
            self::$trackedHandles['HANDLE:' . $handle] = $allocated;
        }
        return $allocated;
    }
    public static function getHandle(AvisFormContext $DLL, int $handle): mixed {
        return $DLL->exec("_FG_Get($handle)");
    }
    public static function setHandle(AvisFormContext $DLL, int $handle, mixed $sourcePtr, int $size): void {
        $DLL->exec("_FG_Set($handle, $sourcePtr, $size)");
    }
    public static function createTrackedRoot(
    AvisFormContext $DLL,
    int $slotId = 1,
    string $namespace = self::NS_MODS
    ): array {
        if (!self::isRootLinked($DLL)) {
            self::initEngine($DLL);
        }
        $rootDir = AvisRoot::getRootDir($DLL);
        $workDir = AvisRoot::getWorkDir($DLL);
        $payload = json_encode([
        'rootDir' => $rootDir,
        'workDir' => $workDir,
        'hwnd' => (int)$DLL->win->hwnd,
        ], JSON_UNESCAPED_SLASHES);
        $byteSize = strlen($payload) + 1;
        $trackerHandle = self::letEx($DLL, $namespace, $slotId, $byteSize);
        $escapedPayload = addslashes($payload);
        self::setEx($DLL, $namespace, $slotId, '"' . $escapedPayload . '"', $byteSize);
        $rootRecord = [
        'handle' => $trackerHandle,
        'namespace' => $namespace,
        'slotId' => $slotId,
        'rootDir' => $rootDir,
        'workDir' => $workDir,
        'linked' => self::isRootLinked($DLL),
        ];
        self::$trackedHandles['ROOT:' . $namespace . ':' . $slotId] = $rootRecord;
        return $rootRecord;
    }
    public static function getTrackedRoot(int $slotId = 1, string $namespace = self::NS_MODS): ?array {
        return self::$trackedHandles['ROOT:' . $namespace . ':' . $slotId] ?? null;
    }
    public static function getAllTrackedHandles(): array {
        return self::$trackedHandles;
    }
    public static function removeTrackedRoot(
    AvisFormContext $DLL,
    int $slotId = 1,
    string $namespace = self::NS_MODS
    ): bool {
        unset(self::$trackedHandles['ROOT:' . $namespace . ':' . $slotId]);
        return self::delEx($DLL, $namespace, $slotId);
    }
    public static function registerTab(
    AvisFormContext $DLL,
    int $tabCtrlHwnd,
    int $tabIndex,
    int $editorHwnd,
    string $filePath,
    string $title
    ): bool {
        $escapedPath = addslashes($filePath);
        $escapedTitle = addslashes($title);
        $result = (int)$DLL->exec(
        "AvisTrack_RegisterTab($tabCtrlHwnd, $tabIndex, $editorHwnd, \"$escapedPath\", \"$escapedTitle\")"
        );
        if ($result !== 0) {
            self::$trackedHandles['TAB:' . $tabCtrlHwnd . ':' . $tabIndex] = [
            'tabCtrl' => $tabCtrlHwnd,
            'index' => $tabIndex,
            'editor' => $editorHwnd,
            'path' => $filePath,
            'title' => $title,
            ];
        }
        return $result !== 0;
    }
    public static function findOpenFile(AvisFormContext $DLL, string $filePath, mixed $outRecordPtr): bool {
        $escapedPath = addslashes($filePath);
        return (int)$DLL->exec("AvisTrack_FindOpenFileW(\"$escapedPath\", $outRecordPtr)") !== 0;
    }
    public static function getTabByIndex(
    AvisFormContext $DLL,
    int $tabCtrlHwnd,
    int $tabIndex,
    mixed $outRecordPtr
    ): bool {
        return (int)$DLL->exec("AvisTrack_GetTabByIndex($tabCtrlHwnd, $tabIndex, $outRecordPtr)") !== 0;
    }
    public static function getTabEditorHwnd(AvisFormContext $DLL, int $tabCtrlHwnd, int $tabIndex): int {
        return (int)$DLL->exec("AvisTrack_GetTabEditorHwnd($tabCtrlHwnd, $tabIndex)");
    }
    public static function setTabDirty(AvisFormContext $DLL, int $tabCtrlHwnd, int $tabIndex, bool $isDirty): bool {
        $flag = $isDirty ? 1 : 0;
        return (int)$DLL->exec("AvisTrack_SetTabDirty($tabCtrlHwnd, $tabIndex, $flag)") !== 0;
    }
    public static function closeTab(AvisFormContext $DLL, int $tabCtrlHwnd, int $tabIndex): bool {
        unset(self::$trackedHandles['TAB:' . $tabCtrlHwnd . ':' . $tabIndex]);
        return (int)$DLL->exec("AvisTrack_CloseTab($tabCtrlHwnd, $tabIndex)") !== 0;
    }
    public static function getTabCount(AvisFormContext $DLL, int $tabCtrlHwnd): int {
        return (int)$DLL->exec("AvisTrack_GetTabCount($tabCtrlHwnd)");
    }
}
