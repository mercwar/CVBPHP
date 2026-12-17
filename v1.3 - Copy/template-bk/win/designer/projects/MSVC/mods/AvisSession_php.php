<?php
class AvisSession {
    private static int $activeSession = 0;
    private static array $trackedSessions = [];
    private static int $sessSlotCounter = 200;
    // -------------------------------------------------------------------------
    // Core Session & Workspace Exports (AvisSess_*)
    // -------------------------------------------------------------------------
    public static function initPaths(AvisFormContext $DLL, ?string $avisRootDir = null): bool {
        $rootDir = $avisRootDir ?? AvisRoot::getRootDir($DLL);
        $escapedRoot = addslashes($rootDir);
        return (int)$DLL->exec("AvisSess_InitPathsW(\"$escapedRoot\")") !== 0;
    }
    public static function loginUser(AvisFormContext $DLL, string $userName): int {
        self::initPaths($DLL);
        $escapedUser = addslashes($userName);
        $hSession = (int)$DLL->exec("AvisSess_LoginUserW(\"$escapedUser\")");
        if ($hSession !== 0) {
            self::$activeSession = $hSession;
            $slotId = self::$sessSlotCounter++;
            $trackerHandle = AvisTracker::letEx($DLL, AvisTracker::NS_MODS, $slotId, 64);
            self::$trackedSessions['SESS:' . $hSession] = [
            'slotId' => $slotId,
            'trackerHandle' => $trackerHandle,
            'hSession' => $hSession,
            'user' => $userName,
            ];
            if (class_exists('MercG')) {
                MercG::setCookie($DLL, 'active_user', $userName, 'msvc');
            }
        }
        return $hSession;
    }
    public static function logout(AvisFormContext $DLL, ?int $hSession = null): void {
        $session = $hSession ?? self::$activeSession;
        if ($session === 0) {
            return;
        }
        if (isset(self::$trackedSessions['SESS:' . $session])) {
            AvisTracker::delEx($DLL, AvisTracker::NS_MODS, self::$trackedSessions['SESS:' . $session]['slotId']);
            unset(self::$trackedSessions['SESS:' . $session]);
        }
        if ($session === self::$activeSession) {
            self::$activeSession = 0;
        }
        $DLL->exec("AvisSess_Logout($session)");
    }
    public static function switchWorkspace(
    AvisFormContext $DLL,
    string $workspaceName,
    string $dbFileName = 'projects.db',
    ?int $hSession = null
    ): bool {
        $session = $hSession ?? self::$activeSession;
        $escapedWs = addslashes($workspaceName);
        $escapedDb = addslashes($dbFileName);
        $ok = (int)$DLL->exec(
        "AvisSess_SwitchWorkspaceW($session, \"$escapedWs\", \"$escapedDb\")"
        ) !== 0;
        if ($ok && class_exists('MercG')) {
            MercG::setCookie($DLL, 'active_workspace', $workspaceName, 'msvc');
            MercG::setCookie($DLL, 'active_db', $dbFileName, 'msvc');
        }
        return $ok;
    }
    public static function getUserVar(
    AvisFormContext $DLL,
    string $key,
    string $default = '',
    int $maxChars = 4096,
    ?int $hSession = null
    ): string {
        $session = $hSession ?? self::$activeSession;
        $escapedKey = addslashes($key);
        $escapedDef = addslashes($default);
        return (string)$DLL->exec(
        "AvisSess_GetUserVarW($session, \"$escapedKey\", \"$escapedDef\", $maxChars)"
        );
    }
    public static function setUserVar(
    AvisFormContext $DLL,
    string $key,
    string $value,
    ?int $hSession = null
    ): bool {
        $session = $hSession ?? self::$activeSession;
        $escapedKey = addslashes($key);
        $escapedVal = addslashes($value);
        return (int)$DLL->exec(
        "AvisSess_SetUserVarW($session, \"$escapedKey\", \"$escapedVal\")"
        ) !== 0;
    }
    public static function getInfo(AvisFormContext $DLL, mixed $outInfoPtr, ?int $hSession = null): bool {
        $session = $hSession ?? self::$activeSession;
        return (int)$DLL->exec("AvisSess_GetInfo($session, $outInfoPtr)") !== 0;
    }
    public static function exec(
    AvisFormContext $DLL,
    string $sql,
    int $maxErrChars = 1024,
    ?int $hSession = null
    ): bool {
        $session = $hSession ?? self::$activeSession;
        $escapedSql = addslashes($sql);
        $result = (int)$DLL->exec("AvisSess_ExecW($session, \"$escapedSql\", $maxErrChars)");
        if ($result === 0 && class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY Session SQL Error', __FILE__, __LINE__, "Session SQL failed: {$sql
        }
        ");
    }
    return $result !== 0;
}

public static function queryJson(
AvisFormContext $DLL,
string $sql,
int $maxJsonBytes = 65536,
?int $hSession = null
): array {
    $session = $hSession ?? self::$activeSession;
    $escapedSql = addslashes($sql);
    $rawJson = (string)$DLL->exec("AvisSess_QueryJsonUtf8W($session, \"$escapedSql\", $maxJsonBytes)");
    if ($rawJson === '') {
        return [];
    }
    $decoded = json_decode($rawJson, true);
    return is_array($decoded) ? $decoded : [];
}

public static function exportTemplate(
AvisFormContext $DLL,
string $sql,
string $outFilePath,
string $rowTemplateUtf8,
?int $hSession = null
): bool {
    $session = $hSession ?? self::$activeSession;
    $escapedSql = addslashes($sql);
    $escapedPath = addslashes($outFilePath);
    $escapedTpl = addslashes($rowTemplateUtf8);
    return (int)$DLL->exec(
    "AvisSess_ExportTemplateW($session, \"$escapedSql\", \"$escapedPath\", \"$escapedTpl\")"
    ) !== 0;
}

// -------------------------------------------------------------------------
// Database-Backed Project Store (Replaces Loose Project Files)
// -------------------------------------------------------------------------
public static function initProjectStore(AvisFormContext $DLL, ?int $hSession = null): bool {
    $session = $hSession ?? self::$activeSession;
    $createProjects = 'CREATE TABLE IF NOT EXISTS avis_projects ('
    . 'id INTEGER PRIMARY KEY AUTOINCREMENT, '
    . 'project_name TEXT UNIQUE NOT NULL, '
    . 'target_type TEXT DEFAULT "exe", '
    . 'compiler_flags TEXT DEFAULT "/nologo /O2 /W3 /MD", '
    . 'linker_libs TEXT DEFAULT "user32.lib kernel32.lib", '
    . 'updated_at TEXT DEFAULT CURRENT_TIMESTAMP'
    . ')';
    $createUnits = 'CREATE TABLE IF NOT EXISTS avis_project_units ('
    . 'id INTEGER PRIMARY KEY AUTOINCREMENT, '
    . 'project_name TEXT NOT NULL, '
    . 'unit_name TEXT NOT NULL, '
    . 'unit_type TEXT DEFAULT "cpp", '
    . 'source_code TEXT DEFAULT "", '
    . 'is_dirty INTEGER DEFAULT 0, '
    . 'UNIQUE(project_name, unit_name)'
    . ')';
    return self::exec($DLL, $createProjects, 1024, $session)
    && self::exec($DLL, $createUnits, 1024, $session);
}

public static function saveProjectMeta(
AvisFormContext $DLL,
string $projectName,
string $targetType = 'exe',
string $compilerFlags = '/nologo /O2 /W3 /MD',
string $linkerLibs = 'user32.lib kernel32.lib',
?int $hSession = null
): bool {
    $pName = str_replace("'", "''", $projectName);
    $tType = str_replace("'", "''", $targetType);
    $cFlags = str_replace("'", "''", $compilerFlags);
    $lLibs = str_replace("'", "''", $linkerLibs);
    $sql = "INSERT INTO avis_projects (project_name, target_type, compiler_flags, linker_libs, updated_at) "
    . "VALUES ('{$pName
}

', '{$tType
}

', '{$cFlags
}

', '{$lLibs
}

', CURRENT_TIMESTAMP) "
. "ON CONFLICT(project_name) DO UPDATE SET "
. "target_type=excluded.target_type, compiler_flags=excluded.compiler_flags, "
. "linker_libs=excluded.linker_libs, updated_at=CURRENT_TIMESTAMP";
return self::exec($DLL, $sql, 1024, $hSession);
}

public static function saveProjectUnit(
AvisFormContext $DLL,
string $projectName,
string $unitName,
string $sourceCode,
string $unitType = 'cpp',
?int $hSession = null
): bool {
    $pName = str_replace("'", "''", $projectName);
    $uName = str_replace("'", "''", $unitName);
    $uType = str_replace("'", "''", $unitType);
    $code = str_replace("'", "''", $sourceCode);
    $sql = "INSERT INTO avis_project_units (project_name, unit_name, unit_type, source_code, is_dirty) "
    . "VALUES ('{$pName
}

', '{$uName
}

', '{$uType
}

', '{$code
}

', 0) "
. "ON CONFLICT(project_name, unit_name) DO UPDATE SET "
. "unit_type=excluded.unit_type, source_code=excluded.source_code, is_dirty=0";
return self::exec($DLL, $sql, 1024, $hSession);
}

public static function loadProjectMeta(AvisFormContext $DLL, string $projectName, ?int $hSession = null): ?array {
    $pName = str_replace("'", "''", $projectName);
    $rows = self::queryJson(
    $DLL,
    "SELECT * FROM avis_projects WHERE project_name = '{$pName
}

' LIMIT 1",
16384,
$hSession
);
return $rows[0] ?? null;
}

public static function loadProjectUnits(AvisFormContext $DLL, string $projectName, ?int $hSession = null): array {
    $pName = str_replace("'", "''", $projectName);
    return self::queryJson(
    $DLL,
    "SELECT id, unit_name, unit_type, source_code, is_dirty FROM avis_project_units WHERE project_name = '{$pName
}

' ORDER BY unit_name ASC",
65536,
$hSession
);
}

public static function listProjects(AvisFormContext $DLL, ?int $hSession = null): array {
    return self::queryJson(
    $DLL,
    'SELECT id, project_name, target_type, updated_at FROM avis_projects ORDER BY updated_at DESC',
    32768,
    $hSession
    );
}

public static function deleteProject(AvisFormContext $DLL, string $projectName, ?int $hSession = null): bool {
    $pName = str_replace("'", "''", $projectName);
    return self::exec($DLL, "DELETE FROM avis_project_units WHERE project_name = '{$pName
}

'", 1024, $hSession)
&& self::exec($DLL, "DELETE FROM avis_projects WHERE project_name = '{$pName
}

'", 1024, $hSession);
}

public static function getActiveSession(): int {
    return self::$activeSession;
}

public static function getTrackedSessions(): array {
    return self::$trackedSessions;
}

}
