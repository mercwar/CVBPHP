<?php
class AvisMsvc {
    private static bool $initialized = false;
    private static int $toolchainSlotId = 600;
    private static int $buildSlotCounter = 610;
    private static array $buildHistory = [];
    // -------------------------------------------------------------------------
    // Readiness, Initialization & Toolchain Discovery
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisMsvc_IsReady()') !== 0;
    }
    public static function init(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_Init($argList)");
        self::registerToolchainTracker($DLL);
        return $result;
    }
    public static function initX64(AvisFormContext $DLL): bool {
        $ok = (int)$DLL->exec('AvisMsvc_InitX64()') !== 0;
        if ($ok) {
            self::registerToolchainTracker($DLL);
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY MSVC Init Error', __FILE__, __LINE__, 'AvisMsvc_InitX64() failed to initialize x64 environment.');
        }
        return $ok;
    }
    public static function shutdown(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        if (self::$initialized && class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_MODS, self::$toolchainSlotId);
        }
        self::$initialized = false;
        return $DLL->exec("AvisMsvc_Shutdown($argList)");
    }
    public static function findVsInstall(AvisFormContext $DLL, int $maxChars = 1024): string {
        return (string)$DLL->exec("AvisMsvc_FindVsInstallW($maxChars)");
    }
    public static function findVcVars(AvisFormContext $DLL, int $maxChars = 1024): string {
        return (string)$DLL->exec("AvisMsvc_FindVcVarsW($maxChars)");
    }
    public static function getVar(AvisFormContext $DLL, string $varName, int $maxChars = 8192): string {
        $eVar = addslashes($varName);
        return (string)$DLL->exec("AvisMsvc_GetVarW(\"$eVar\", $maxChars)");
    }
    public static function getToolPath(AvisFormContext $DLL, string $toolExe, int $maxChars = 1024): string {
        $eTool = addslashes($toolExe);
        return (string)$DLL->exec("AvisMsvc_GetToolPathW(\"$eTool\", $maxChars)");
    }
    public static function getSummary(AvisFormContext $DLL, int $maxChars = 4096): string {
        return (string)$DLL->exec("AvisMsvc_GetSummaryW($maxChars)");
    }
    public static function getInfo(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        return $DLL->exec("AvisMsvc_GetInfoW($argList)");
    }
    // -------------------------------------------------------------------------
    // Compilation & Build Targets (EXE, DLL, OBJ, RC, NMAKE, Custom Tool)
    // -------------------------------------------------------------------------
    public static function compileExe(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_CompileExeW($argList)");
        self::trackBuild($DLL, 'EXE', $args, $result);
        return $result;
    }
    public static function compileDll(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_CompileDllW($argList)");
        self::trackBuild($DLL, 'DLL', $args, $result);
        return $result;
    }
    public static function compileObj(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_CompileObjW($argList)");
        self::trackBuild($DLL, 'OBJ', $args, $result);
        return $result;
    }
    public static function compileRc(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_CompileRcW($argList)");
        self::trackBuild($DLL, 'RC', $args, $result);
        return $result;
    }
    public static function runNmake(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_RunNmakeW($argList)");
        self::trackBuild($DLL, 'NMAKE', $args, $result);
        return $result;
    }
    public static function runTool(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        $result = $DLL->exec("AvisMsvc_RunToolW($argList)");
        self::trackBuild($DLL, 'TOOL', $args, $result);
        return $result;
    }
    public static function execTool(
    AvisFormContext $DLL,
    string $cmdLine,
    ?string $workDir = null,
    int $maxChars = 65536
    ): string {
        $resolvedDir = $workDir ?? self::resolveWorkDir($DLL);
        $eDir = addslashes($resolvedDir);
        $eCmd = addslashes($cmdLine);
        $output = (string)$DLL->exec("AvisMsvc_ExecToolW(\"$eDir\", \"$eCmd\", $maxChars)");
        self::trackBuild($DLL, 'EXEC_TOOL', [$resolvedDir, $cmdLine], $output);
        return $output;
    }
    // -------------------------------------------------------------------------
    // Build Diagnostics & Output Inspection
    // -------------------------------------------------------------------------
    public static function getLastOutput(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        return $DLL->exec("AvisMsvc_GetLastOutputW($argList)");
    }
    public static function getLastExitCode(AvisFormContext $DLL, mixed ...$args): int {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        return (int)$DLL->exec("AvisMsvc_GetLastExitCode($argList)");
    }
    public static function getDiagCount(AvisFormContext $DLL, mixed ...$args): int {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        return (int)$DLL->exec("AvisMsvc_GetDiagCount($argList)");
    }
    public static function getDiag(AvisFormContext $DLL, mixed ...$args): mixed {
        $argList = implode(', ', array_map([self::class, 'formatArg'], $args));
        return $DLL->exec("AvisMsvc_GetDiag($argList)");
    }
    public static function getBuildHistory(): array {
        return self::$buildHistory;
    }
    // -------------------------------------------------------------------------
    // Internal Tracker, Cookie & Path Helpers
    // -------------------------------------------------------------------------
    private static function registerToolchainTracker(AvisFormContext $DLL): void {
        self::$initialized = true;
        if (class_exists('AvisTracker')) {
            AvisTracker::letEx($DLL, AvisTracker::NS_MODS, self::$toolchainSlotId, 64);
        }
        if (class_exists('MercG')) {
            MercG::setCookie($DLL, 'msvc_x64_ready', '1', 'msvc');
        }
    }
    private static function trackBuild(AvisFormContext $DLL, string $buildKind, array $args, mixed $result): void {
        $slotId = self::$buildSlotCounter++;
        $exitCode = self::getLastExitCode($DLL);
        if (class_exists('AvisTracker')) {
            AvisTracker::letEx($DLL, AvisTracker::NS_MODS, $slotId, 64);
        }
        self::$buildHistory[] = [
        'slotId' => $slotId,
        'kind' => $buildKind,
        'args' => $args,
        'exitCode' => $exitCode,
        ];
        if ($exitCode !== 0 && class_exists('CYHYBox')) {
            $log = (string)self::getLastOutput($DLL);
            CYHYBox::showReportW(
            $DLL,
            "CYHY Build Failed ({$buildKind
        }
        )",
        __FILE__,
        __LINE__,
        "Build exited with code {$exitCode
    }
    ",
    $log
    );
}

}

private static function resolveWorkDir(AvisFormContext $DLL): string {
    if (class_exists('AvisTracker')) {
        $root = AvisTracker::getTrackedRoot(1);
        if ($root !== null && !empty($root['workDir'])) {
            return $root['workDir'];
        }
    }
    return class_exists('AvisRoot') ? AvisRoot::getWorkDir($DLL) : '';
}

private static function formatArg(mixed $value): string {
    if (is_string($value)) {
        return '"' . addslashes($value) . '"';
    }
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    if ($value === null) {
        return '0';
    }
    return (string)$value;
}

}
