<?php
class AvisPhp {
    private static bool $initialized = false;
    private static int $phpEngineSlotId = 1300;
    private static int $cdataSlotId = 1310;
    private static array $execHistory = [];
    // -------------------------------------------------------------------------
    // Readiness, Initialization & Configuration (AvisPhp_IsReady / InitAppW / ShutdownApp / SetIniFileW / SetSessionFileW)
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisPhp_IsReady()') !== 0;
    }
    public static function initApp(
    AvisFormContext $DLL,
    string $iniPath = '',
    string $sessionFilePath = ''
    ): bool {
        if (self::$initialized) {
            return true;
        }
        $resolvedIni = $iniPath !== '' ? self::resolvePath($DLL, $iniPath) : '';
        $resolvedSess = $sessionFilePath !== '' ? self::resolvePath($DLL, $sessionFilePath) : '';
        $eIni = addslashes($resolvedIni);
        $eSess = addslashes($resolvedSess);
        $ok = (int)$DLL->exec("AvisPhp_InitAppW(\"$eIni\", \"$eSess\")") !== 0;
        if ($ok) {
            self::$initialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_MODS, self::$phpEngineSlotId, 64);
            }
            if (class_exists('MercG')) {
                MercG::setCookie($DLL, 'avis_php_ready', '1', 'msvc');
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY PHP Engine Error', __FILE__, __LINE__, 'AvisPhp_InitAppW() failed.');
        }
        return $ok;
    }
    public static function shutdownApp(AvisFormContext $DLL): void {
        if (self::$initialized) {
            $DLL->exec('AvisPhp_ShutdownApp()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_MODS, self::$phpEngineSlotId);
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$cdataSlotId);
            }
            self::$initialized = false;
        }
    }
    public static function setIniFile(AvisFormContext $DLL, string $iniPath): bool {
        $resolved = self::resolvePath($DLL, $iniPath);
        $eIni = addslashes($resolved);
        return (int)$DLL->exec("AvisPhp_SetIniFileW(\"$eIni\")") !== 0;
    }
    public static function setSessionFile(AvisFormContext $DLL, string $sessionFilePath): bool {
        $resolved = self::resolvePath($DLL, $sessionFilePath);
        $eSess = addslashes($resolved);
        return (int)$DLL->exec("AvisPhp_SetSessionFileW(\"$eSess\")") !== 0;
    }
    // -------------------------------------------------------------------------
    // Script, Eval & Command Execution (AvisPhp_RunFileW / EvalW / CommandW)
    // -------------------------------------------------------------------------
    public static function runFile(AvisFormContext $DLL, string $scriptPath): bool {
        $resolved = self::resolvePath($DLL, $scriptPath);
        $ePath = addslashes($resolved);
        $ok = (int)$DLL->exec("AvisPhp_RunFileW(\"$ePath\")") !== 0;
        self::$execHistory[] = ['type' => 'file', 'target' => $resolved, 'ok' => $ok];
        if (!$ok && class_exists('CYHYBox')) {
            $errStream = self::streamRead($DLL, 16384);
            CYHYBox::showReportW(
            $DLL,
            'CYHY PHP Script Error',
            $resolved,
            0,
            "AvisPhp_RunFileW failed: {$resolved
        }
        ",
        $errStream
        );
    }
    return $ok;
}

public static function evalCode(AvisFormContext $DLL, string $phpCode): bool {
    $eCode = addslashes($phpCode);
    $ok = (int)$DLL->exec("AvisPhp_EvalW(\"$eCode\")") !== 0;
    self::$execHistory[] = ['type' => 'eval', 'target' => substr($phpCode, 0, 80), 'ok' => $ok];
    if (!$ok && class_exists('CYHYBox')) {
        $errStream = self::streamRead($DLL, 16384);
        CYHYBox::showReportW(
        $DLL,
        'CYHY PHP Eval Error',
        __FILE__,
        __LINE__,
        'AvisPhp_EvalW failed.',
        $errStream
        );
    }
    return $ok;
}

public static function command(
AvisFormContext $DLL,
string $cmd,
string $arg1 = '',
string $arg2 = ''
): int {
    $eCmd = addslashes($cmd);
    $eArg1 = addslashes($arg1);
    $eArg2 = addslashes($arg2);
    return (int)$DLL->exec("AvisPhp_CommandW(\"$eCmd\", \"$eArg1\", \"$eArg2\")");
}

// -------------------------------------------------------------------------
// Output Stream Buffer Management (AvisPhp_StreamClear / ReadW / FlushToFileW / PushToHwnd)
// -------------------------------------------------------------------------
public static function streamClear(AvisFormContext $DLL): void {
    $DLL->exec('AvisPhp_StreamClear()');
}

public static function streamRead(AvisFormContext $DLL, int $maxChars = 65536): string {
    return (string)$DLL->exec("AvisPhp_StreamReadW($maxChars)");
}

public static function streamFlushToFile(AvisFormContext $DLL, string $outFilePath): bool {
    $resolved = self::resolvePath($DLL, $outFilePath);
    $ePath = addslashes($resolved);
    return (int)$DLL->exec("AvisPhp_StreamFlushToFileW(\"$ePath\")") !== 0;
}

public static function streamPushToHwnd(AvisFormContext $DLL, int $targetHwnd): bool {
    if ($targetHwnd <= 0) {
        return false;
    }
    return (int)$DLL->exec("AvisPhp_StreamPushToHwnd($targetHwnd)") !== 0;
}

// -------------------------------------------------------------------------
// Binary CData Bridge (AvisPhp_SetCData / GetCData — Tracked in MW_KERN)
// -------------------------------------------------------------------------
public static function setCData(AvisFormContext $DLL, mixed $dataPtr, int $byteSize): bool {
    $ok = (int)$DLL->exec("AvisPhp_SetCData($dataPtr, $byteSize)") !== 0;
    if ($ok && class_exists('AvisTracker')) {
        AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$cdataSlotId, max(64, $byteSize));
    }
    return $ok;
}

public static function getCData(AvisFormContext $DLL, mixed $outBufPtr, int $maxBytes): int {
    return (int)$DLL->exec("AvisPhp_GetCData($outBufPtr, $maxBytes)");
}

// -------------------------------------------------------------------------
// High-Level Database & Output Helpers
// -------------------------------------------------------------------------
/**
* Clears the stream, executes PHP code, and returns the captured output buffer directly.
*/
public static function evalAndCapture(
AvisFormContext $DLL,
string $phpCode,
int $maxChars = 65536
): string {
    self::streamClear($DLL);
    self::evalCode($DLL, $phpCode);
    return self::streamRead($DLL, $maxChars);
}

/**
* Loads a PHP unit stored in AvisSession SQL storage and runs it inside AvisPhp.
*/
public static function evalSessionUnit(
AvisFormContext $DLL,
string $projectName,
string $unitName,
int $targetHwnd = 0
): string {
    if (!class_exists('AvisSession')) {
        return '';
    }
    $units = AvisSession::loadProjectUnits($DLL, $projectName);
    $source = '';
    foreach ($units as $unit) {
        if (($unit['unit_name'] ?? '') === $unitName) {
            $source = (string)($unit['source_code'] ?? '');
            break;
        }
    }
    if ($source === '') {
        return '';
    }
    // Strip leading <?php tag if present before passing to AvisPhp_EvalW
    $cleanCode = preg_replace('/^\s*<\?(?:php)?\s*/i', '', $source) ?? $source;
    self::streamClear($DLL);
    self::evalCode($DLL, $cleanCode);
    if ($targetHwnd > 0) {
        self::streamPushToHwnd($DLL, $targetHwnd);
    }
    return self::streamRead($DLL, 65536);
}

public static function isInitialized(): bool {
    return self::$initialized;
}

public static function getExecHistory(): array {
    return self::$execHistory;
}

private static function resolvePath(AvisFormContext $DLL, string $path): string {
    if (class_exists('AvisFio')) {
        return AvisFio::resolvePath($DLL, $path);
    }
    return $path;
}

}
