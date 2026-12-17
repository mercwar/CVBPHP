<?php
class AvisMsvcEx {
    private static int $activePid = 0;
    private static int $procSlotId = 700;
    private static array $trackedTargets = [];
    // -------------------------------------------------------------------------
    // Readiness & Process Launch / Attach / Stop (AvisMsvcEx_*)
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisMsvcEx_IsReady()') !== 0;
    }
    public static function launchTarget(
    AvisFormContext $DLL,
    string $exePath,
    string $args = '',
    ?string $workDir = null,
    bool $debugMode = true
    ): int {
        $resolvedExe = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $exePath) : $exePath;
        $resolvedDir = $workDir ?? dirname($resolvedExe);
        $eExe = addslashes($resolvedExe);
        $eArg = addslashes($args);
        $eDir = addslashes($resolvedDir);
        $dbg = $debugMode ? 1 : 0;
        $pid = (int)$DLL->exec("AvisMsvcEx_LaunchTargetW(\"$eExe\", \"$eArg\", \"$eDir\", $dbg)");
        if ($pid > 0) {
            self::$activePid = $pid;
            self::trackProcess($DLL, $pid, $resolvedExe, $debugMode);
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW(
            $DLL,
            'CYHY Target Launch Error',
            $resolvedExe,
            0,
            "Failed to launch target executable: {$resolvedExe
        }
        "
        );
    }
    return $pid;
}

public static function attachPid(AvisFormContext $DLL, int $pid): bool {
    $ok = (int)$DLL->exec("AvisMsvcEx_AttachPid($pid)") !== 0;
    if ($ok) {
        self::$activePid = $pid;
        self::trackProcess($DLL, $pid, 'attached_pid_' . $pid, true);
    }
    return $ok;
}

public static function stopTarget(AvisFormContext $DLL): bool {
    $ok = (int)$DLL->exec('AvisMsvcEx_StopTarget()') !== 0;
    if (self::$activePid > 0) {
        unset(self::$trackedTargets[self::$activePid]);
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$procSlotId);
        }
        self::$activePid = 0;
    }
    return $ok;
}

public static function isRunning(AvisFormContext $DLL): bool {
    $running = (int)$DLL->exec('AvisMsvcEx_IsRunning()') !== 0;
    if (!$running && self::$activePid > 0) {
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$procSlotId);
        }
        self::$activePid = 0;
    }
    return $running;
}

public static function getLastExitCode(AvisFormContext $DLL): int {
    return (int)$DLL->exec('AvisMsvcEx_GetLastExitCode()');
}

// -------------------------------------------------------------------------
// Debug Output Log Capture
// -------------------------------------------------------------------------
public static function readDebugLog(AvisFormContext $DLL, int $maxChars = 65536): string {
    return (string)$DLL->exec("AvisMsvcEx_ReadDebugLogW($maxChars)");
}

public static function clearDebugLog(AvisFormContext $DLL): void {
    $DLL->exec('AvisMsvcEx_ClearDebugLog()');
}

public static function getActivePid(): int {
    return self::$activePid;
}

public static function getTrackedTargets(): array {
    return self::$trackedTargets;
}

private static function trackProcess(
AvisFormContext $DLL,
int $pid,
string $exePath,
bool $debugMode
): void {
    if (class_exists('AvisTracker')) {
        AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$procSlotId, 64);
    }
    self::$trackedTargets[$pid] = [
    'slotId' => self::$procSlotId,
    'pid' => $pid,
    'exePath' => $exePath,
    'debugMode' => $debugMode,
    ];
    if (class_exists('MercG')) {
        MercG::setCookie($DLL, 'last_target_exe', $exePath, 'msvc');
        MercG::setCookie($DLL, 'last_target_pid', (string)$pid, 'msvc');
    }
}

}
