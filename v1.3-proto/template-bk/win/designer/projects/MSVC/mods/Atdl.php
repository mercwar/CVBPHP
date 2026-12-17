<?php
class Atdl {
    public const APT_STA = 0;
    public const APT_MTA = 1;
    public const OBJ_APARTMENT = 1;
    public const OBJ_PROCESS = 2;
    public const OBJ_THREAD = 3;
    public const OBJ_FIBER = 4;
    public const OBJ_TIMER = 5;
    public const STATE_IDLE = 0;
    public const STATE_RUNNING = 1;
    public const STATE_COMPLETED = 2;
    public const STATE_TIMEOUT = 3;
    public const STATE_TERMINATED = 4;
    public const STATE_ERROR = -1;
    private static bool $initialized = false;
    private static int $aptModel = self::APT_STA;
    private static array $trackedSlots = [];
    // -------------------------------------------------------------------------
    // 1. Engine & COM Apartment Lifecycle (7 Exports)
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('Atdl_IsReady()') !== 0;
    }
    public static function init(AvisFormContext $DLL, int $apartmentModel = self::APT_STA): bool {
        if (self::$initialized) {
            return true;
        }
        $ok = (int)$DLL->exec("Atdl_Init($apartmentModel)") !== 0;
        if ($ok) {
            self::$initialized = true;
            self::$aptModel = $apartmentModel;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, 0x41540000, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY ATDL Error', __FILE__, __LINE__, 'Atdl_Init() failed.');
        }
        return $ok;
    }
    public static function shutdown(AvisFormContext $DLL): void {
        foreach (array_keys(self::$trackedSlots) as $slotId) {
            self::untrackSlot($DLL, (int)$slotId);
        }
        self::$trackedSlots = [];
        if (self::$initialized) {
            $DLL->exec('Atdl_Shutdown()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, 0x41540000);
            }
            self::$initialized = false;
        }
    }
    public static function enterApartment(AvisFormContext $DLL, int $apartmentModel = self::APT_MTA): bool {
        return (int)$DLL->exec("Atdl_EnterApartment($apartmentModel)") !== 0;
    }
    public static function leaveApartment(AvisFormContext $DLL): void {
        $DLL->exec('Atdl_LeaveApartment()');
    }
    public static function getApartmentThreadId(AvisFormContext $DLL): int {
        return (int)$DLL->exec('Atdl_GetApartmentThreadId()');
    }
    public static function pumpMessages(AvisFormContext $DLL, int $maxMilliseconds = 10): int {
        return (int)$DLL->exec("Atdl_PumpMessages($maxMilliseconds)");
    }
    // -------------------------------------------------------------------------
    // 2. Process Management & Timeout Enforcement (5 Exports)
    // -------------------------------------------------------------------------
    public static function spawnProcess(
    AvisFormContext $DLL,
    string $exePath,
    string $args = '',
    ?string $workDir = null,
    int $timeoutMs = 30000,
    bool $hiddenWindow = true
    ): int {
        self::ensureInitialized($DLL);
        $resolvedExe = self::resolvePath($DLL, $exePath);
        $resolvedDir = $workDir ?? self::resolveWorkDir($DLL);
        $eExe = addslashes($resolvedExe);
        $eArg = addslashes($args);
        $eDir = addslashes($resolvedDir);
        $hide = $hiddenWindow ? 1 : 0;
        $slotId = (int)$DLL->exec(
        "Atdl_SpawnProcessW(\"$eExe\", \"$eArg\", \"$eDir\", $timeoutMs, $hide)"
        );
        if ($slotId > 0) {
            self::trackSlot($DLL, $slotId, self::OBJ_PROCESS, $resolvedExe, $timeoutMs);
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY Process Spawn Error', $resolvedExe, 0, "Failed to spawn: {$resolvedExe
        }
        ");
    }
    return $slotId;
}

public static function attachProcess(AvisFormContext $DLL, int $pid, int $timeoutMs = 0): int {
    self::ensureInitialized($DLL);
    $slotId = (int)$DLL->exec("Atdl_AttachProcess($pid, $timeoutMs)");
    if ($slotId > 0) {
        self::trackSlot($DLL, $slotId, self::OBJ_PROCESS, 'pid:' . $pid, $timeoutMs);
    }
    return $slotId;
}

public static function waitSlot(AvisFormContext $DLL, int $slotId, int $waitMs = 0): int {
    $state = (int)$DLL->exec("Atdl_WaitSlot($slotId, $waitMs)");
    if (isset(self::$trackedSlots[$slotId])) {
        self::$trackedSlots[$slotId]['state'] = $state;
    }
    return $state;
}

public static function terminateSlot(AvisFormContext $DLL, int $slotId, int $exitCode = 1): bool {
    $ok = (int)$DLL->exec("Atdl_TerminateSlot($slotId, $exitCode)") !== 0;
    if ($ok && isset(self::$trackedSlots[$slotId])) {
        self::$trackedSlots[$slotId]['state'] = self::STATE_TERMINATED;
    }
    return $ok;
}

public static function getProcessId(AvisFormContext $DLL, int $slotId): int {
    return (int)$DLL->exec("Atdl_GetProcessId($slotId)");
}

// -------------------------------------------------------------------------
// 3. Worker Threads & Synchronized Execution (4 Exports)
// -------------------------------------------------------------------------
public static function createWorkerThread(
AvisFormContext $DLL,
string $commandLine,
?string $workDir = null,
int $apartmentModel = self::APT_MTA,
int $timeoutMs = 30000
): int {
    self::ensureInitialized($DLL);
    $resolvedDir = $workDir ?? self::resolveWorkDir($DLL);
    $eCmd = addslashes($commandLine);
    $eDir = addslashes($resolvedDir);
    $slotId = (int)$DLL->exec(
    "Atdl_CreateWorkerThreadW(\"$eCmd\", \"$eDir\", $apartmentModel, $timeoutMs)"
    );
    if ($slotId > 0) {
        self::trackSlot($DLL, $slotId, self::OBJ_THREAD, $commandLine, $timeoutMs);
    }
    elseif (class_exists('CYHYBox')) {
        CYHYBox::showReportW($DLL, 'CYHY Thread Error', __FILE__, __LINE__, "Failed to start worker thread: {$commandLine
    }
    ");
}

return $slotId;
}

public static function suspendThread(AvisFormContext $DLL, int $slotId): int {
    return (int)$DLL->exec("Atdl_SuspendThread($slotId)");
}

public static function resumeThread(AvisFormContext $DLL, int $slotId): int {
    return (int)$DLL->exec("Atdl_ResumeThread($slotId)");
}

public static function getThreadId(AvisFormContext $DLL, int $slotId): int {
    return (int)$DLL->exec("Atdl_GetThreadId($slotId)");
}

// -------------------------------------------------------------------------
// Shared Tracker & Path Helpers (Used by AtdlScheduler)
// -------------------------------------------------------------------------
public static function ensureInitialized(AvisFormContext $DLL): void {
    if (!self::$initialized) {
        self::init($DLL, self::$aptModel);
    }
}

public static function isInitialized(): bool {
    return self::$initialized;
}

public static function trackSlot(
AvisFormContext $DLL,
int $slotId,
int $objType,
string $label,
int $timeoutMs
): void {
    $trackerKey = 0x41540000 | ($slotId & 0xFFFF);
    if (class_exists('AvisTracker')) {
        AvisTracker::letEx($DLL, AvisTracker::NS_KERN, $trackerKey, 64);
    }
    self::$trackedSlots[$slotId] = [
    'slotId' => $slotId,
    'trackerKey' => $trackerKey,
    'objType' => $objType,
    'state' => self::STATE_RUNNING,
    'label' => $label,
    'timeoutMs' => $timeoutMs,
    ];
}

public static function untrackSlot(AvisFormContext $DLL, int $slotId): void {
    if (isset(self::$trackedSlots[$slotId])) {
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$trackedSlots[$slotId]['trackerKey']);
        }
        unset(self::$trackedSlots[$slotId]);
    }
}

public static function getTrackedSlots(): array {
    return self::$trackedSlots;
}

public static function resolvePath(AvisFormContext $DLL, string $path): string {
    if (class_exists('AvisFio')) {
        return AvisFio::resolvePath($DLL, $path);
    }
    return $path;
}

public static function resolveWorkDir(AvisFormContext $DLL): string {
    if (class_exists('AvisTracker')) {
        $root = AvisTracker::getTrackedRoot(1);
        if ($root !== null && !empty($root['workDir'])) {
            return $root['workDir'];
        }
    }
    return class_exists('AvisRoot') ? AvisRoot::getWorkDir($DLL) : '';
}

}
