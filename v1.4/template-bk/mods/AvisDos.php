<?php
class AvisDos {
    private static bool $sessionBound = false;
    private static int $dosSlotId = 500;
    // -------------------------------------------------------------------------
    // Session & Database Batch Script Management (AvisDos_*)
    // -------------------------------------------------------------------------
    public static function bindSession(AvisFormContext $DLL, ?int $hSession = null): bool {
        $session = self::resolveSession($hSession);
        if ($session === 0) {
            return false;
        }
        $ok = (int)$DLL->exec("AvisDos_BindSession($session)") !== 0;
        if ($ok) {
            self::$sessionBound = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$dosSlotId, 64);
            }
        }
        return $ok;
    }
    public static function initBatchTable(AvisFormContext $DLL, ?int $hSession = null): bool {
        $session = self::resolveSession($hSession);
        if (!self::$sessionBound && $session !== 0) {
            self::bindSession($DLL, $session);
        }
        return (int)$DLL->exec("AvisDos_InitBatchTable($session)") !== 0;
    }
    public static function saveBatch(
    AvisFormContext $DLL,
    string $batchName,
    string $scriptBody,
    string $category = 'general',
    ?int $hSession = null
    ): bool {
        $session = self::resolveSession($hSession);
        $eName = addslashes($batchName);
        $eCat = addslashes($category);
        $eBody = addslashes($scriptBody);
        $ok = (int)$DLL->exec("AvisDos_SaveBatchW($session, \"$eName\", \"$eCat\", \"$eBody\")") !== 0;
        if (!$ok && class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY DOS Batch Error', __FILE__, __LINE__, "Failed to save batch: {$batchName
        }
        ");
    }
    return $ok;
}

public static function deleteBatch(
AvisFormContext $DLL,
string $batchName,
?int $hSession = null
): bool {
    $session = self::resolveSession($hSession);
    $eName = addslashes($batchName);
    return (int)$DLL->exec("AvisDos_DeleteBatchW($session, \"$eName\")") !== 0;
}

public static function listBatches(
AvisFormContext $DLL,
int $maxJsonBytes = 65536,
?int $hSession = null
): array {
    $session = self::resolveSession($hSession);
    $rawJson = (string)$DLL->exec("AvisDos_ListBatchesJsonUtf8($session, $maxJsonBytes)");
    if ($rawJson === '') {
        return [];
    }
    $decoded = json_decode($rawJson, true);
    return is_array($decoded) ? $decoded : [];
}

public static function getBatchBody(
AvisFormContext $DLL,
string $batchName,
int $maxBodyBytes = 65536,
?int $hSession = null
): string {
    $session = self::resolveSession($hSession);
    $eName = addslashes($batchName);
    return (string)$DLL->exec("AvisDos_GetBatchBodyUtf8W($session, \"$eName\", $maxBodyBytes)");
}

// -------------------------------------------------------------------------
// Kernel Command & Pipe Execution (AvisDos_PipeExecUtf8 / RunDbBatchW / ExecCmdW)
// -------------------------------------------------------------------------
/**
* Pipes a multi-line script directly into cmd.exe in $workDir and captures stdout/stderr.
*/
public static function pipeExec(
AvisFormContext $DLL,
string $scriptUtf8,
?string $workDir = null,
int $maxChars = 65536
): string {
    $resolvedDir = $workDir ?? (class_exists('AvisRoot') ? AvisRoot::getWorkDir($DLL) : '');
    $eScript = addslashes($scriptUtf8);
    $eDir = addslashes($resolvedDir);
    return (string)$DLL->exec("AvisDos_PipeExecUtf8(\"$eScript\", \"$eDir\", $maxChars)");
}

/**
* Runs a database-stored batch script by name with arguments and captures its output.
*/
public static function runDbBatch(
AvisFormContext $DLL,
string $batchName,
string $args = '',
int $maxChars = 65536,
?int $hSession = null
): string {
    $session = self::resolveSession($hSession);
    $eName = addslashes($batchName);
    $eArgs = addslashes($args);
    return (string)$DLL->exec("AvisDos_RunDbBatchW($session, \"$eName\", \"$eArgs\", $maxChars)");
}

/**
* Executes a single DOS command line and captures output into a wide buffer.
*/
public static function execCmd(
AvisFormContext $DLL,
string $dosCmd,
int $maxChars = 65536
): string {
    $eCmd = addslashes($dosCmd);
    return (string)$DLL->exec("AvisDos_ExecCmdW(\"$eCmd\", $maxChars)");
}

private static function resolveSession(?int $hSession): int {
    if ($hSession !== null && $hSession !== 0) {
        return $hSession;
    }
    return class_exists('AvisSession') ? AvisSession::getActiveSession() : 0;
}

}
