<?php
class AvisConsole {
    private static bool $hostInitialized = false;
    private static int $consoleSlotId = 510;
    // -------------------------------------------------------------------------
    // Host Interface & Thread Pump (DC_InitHostInterface / GetMainThreadId / ProcessHostMessage)
    // -------------------------------------------------------------------------
    public static function initHost(AvisFormContext $DLL): void {
        $DLL->exec('DC_InitHostInterface()');
        self::$hostInitialized = true;
        if (class_exists('AvisTracker')) {
            AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$consoleSlotId, 64);
        }
    }
    public static function isHostInitialized(): bool {
        return self::$hostInitialized;
    }
    public static function getMainThreadId(AvisFormContext $DLL): int {
        return (int)$DLL->exec('DC_GetMainThreadId()');
    }
    public static function processHostMessage(AvisFormContext $DLL, mixed $msgPtr): bool {
        return (int)$DLL->exec("DC_ProcessHostMessage($msgPtr)") !== 0;
    }
    // -------------------------------------------------------------------------
    // Synchronous & Asynchronous Asset Execution (DC_DispatchSync / DC_Execute / AvisCon_ExecuteW)
    // -------------------------------------------------------------------------
    /**
    * Synchronously dispatches an asset/module execution request on the host thread.
    */
    public static function dispatchSync(
    AvisFormContext $DLL,
    string $mode,
    string $path,
    string $name,
    string $extension
    ): int {
        $eMode = addslashes($mode);
        $ePath = addslashes($path);
        $eName = addslashes($name);
        $eExt = addslashes($extension);
        return (int)$DLL->exec("DC_DispatchSync(\"$eMode\", \"$ePath\", \"$eName\", \"$eExt\")");
    }
    /**
    * Executes a tracked module/asset via ANSI DC_Execute.
    */
    public static function executeA(
    AvisFormContext $DLL,
    string $mode,
    string $path,
    string $name,
    string $extension
    ): int {
        $eMode = addslashes($mode);
        $ePath = addslashes($path);
        $eName = addslashes($name);
        $eExt = addslashes($extension);
        return (int)$DLL->exec("DC_Execute(\"$eMode\", \"$ePath\", \"$eName\", \"$eExt\")");
    }
    /**
    * Executes a tracked module/asset via wide-character AvisCon_ExecuteW.
    */
    public static function executeW(
    AvisFormContext $DLL,
    string $mode,
    string $path,
    string $name,
    string $extension
    ): int {
        $eMode = addslashes($mode);
        $ePath = addslashes($path);
        $eName = addslashes($name);
        $eExt = addslashes($extension);
        return (int)$DLL->exec("AvisCon_ExecuteW(\"$eMode\", \"$ePath\", \"$eName\", \"$eExt\")");
    }
    // -------------------------------------------------------------------------
    // Tracked Asset Slot Inspection & Cleanup
    // -------------------------------------------------------------------------
    public static function findTrackedSlot(AvisFormContext $DLL, string $baseName): int {
        $eBase = addslashes($baseName);
        return (int)$DLL->exec("AvisCon_FindTrackedModuleSlotW(\"$eBase\")");
    }
    public static function getSlotHwnd(AvisFormContext $DLL, int $slot): int {
        return (int)$DLL->exec("AvisCon_GetSlotHwnd($slot)");
    }
    public static function unloadAllAssets(AvisFormContext $DLL): void {
        $DLL->exec('AvisCon_UnloadAllTrackedAssets()');
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$consoleSlotId);
        }
        self::$hostInitialized = false;
    }
}
