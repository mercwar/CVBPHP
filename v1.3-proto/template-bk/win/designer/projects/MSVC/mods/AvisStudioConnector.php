<?php
class AvisStudioConnector {
    private static string $activeProject = 'HelloMatrix';
    private static string $activeUnit = 'main.c';
    private static string $lastBinary = '';
    private static int $lastTreeItem = 0;
    /**
    * Connects all JSON-declared controls into AvisMatrix and boots the full Studio stack.
    */
    public static function connect(
    AvisFormContext $DLL,
    string $userName = 'developer',
    string $workspaceName = 'msvc_studio'
    ): array {
        $matrix = AvisDoubleWrap::bootFullStack($DLL, $userName, $workspaceName);
        // Register every control declared in msvc.json into the Hi-Low GUID Matrix
        foreach ($DLL->handles as $ctrlName => $hwnd) {
            AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_UI,
            AvisTracker::NS_WINS,
            'json.ctrl.' . $ctrlName,
            ['name' => $ctrlName, 'hwnd' => (int)$hwnd]
            );
        }
        AvisDoubleWrap::mountStudioSurfaces($DLL, 10, 42, 1240, 540);
        // Seed default HelloMatrix project in SQL if workspace is empty
        if (empty(AvisSession::listProjects($DLL))) {
            AvisSession::saveProjectMeta($DLL, 'HelloMatrix', 'exe', '/nologo /O2 /W3 /MD', 'user32.lib');
            AvisSession::saveProjectUnit(
            $DLL,
            'HelloMatrix',
            'main.c',
            "#include <windows.h>\r\n\r\nint WINAPI WinMain(HINSTANCE hInst, HINSTANCE hPrev, LPSTR lpCmd, int nShow)\r\n{\r\n MessageBoxA(NULL, \"Compiled via CVBPHP Hi-Low GUID Matrix!\", \"MSVC x64 Studio\", 64);\r\n return 0;\r\n}\r\n",
            'cpp'
            );
        }
        self::refreshTree($DLL);
        self::openUnit($DLL, self::$activeProject, self::$activeUnit);
        $rootGuid = $matrix['root']['guid'] ?? 'UNBOUND';
        $msvcNode = $matrix['msvc']['meta'] ?? [];
        $msvcInfo = !empty($msvcNode['ready']) ? 'MSVC x64 Ready' : 'MSVC Pending';
        self::setStatus($DLL, "GUID: {$rootGuid
    }
    | {$msvcInfo
}

");
self::appendLog($DLL, "[MATRIX] Booted full stack. Root GUID: {$rootGuid
}

");
if (!empty($msvcNode['clPath'])) {
    self::appendLog($DLL, "[MSVC] Compiler: {$msvcNode['clPath']
}

");
}

return $matrix;
}

/**
* Tick loop connector: processes ATDL thread completions, debug logs, and TreeView selection changes.
*/
public static function onTick(AvisFormContext $DLL): void {
    $events = AvisDoubleWrap::tickHeartbeat($DLL);
    foreach ($events['atdlCompleted'] as $done) {
        $stateLabel = ($done['state'] === Atdl::STATE_COMPLETED) ? 'COMPLETED' : 'TIMEOUT/ENDED';
        self::appendLog($DLL, "[ATDL:{$done['slotId']
    }
    ] {$stateLabel
}

-> {$done['label']
}

");
if ($done['output'] !== '') {
    self::appendLog($DLL, $done['output']);
}

self::setStatus($DLL, "Async Task #{$done['slotId']
}

{$stateLabel
}

");
}

if ($events['debugLog'] !== '') {
    self::appendLog($DLL, '[DEBUG] ' . trim($events['debugLog']));
}

// Poll TreeView selection changes for dynamically created AvisTree
$hTree = AvisTree::getActiveTree();
if ($hTree !== 0) {
    $sel = AvisTree::getSelectedItem($DLL, $hTree);
    if ($sel !== 0 && $sel !== self::$lastTreeItem) {
        self::$lastTreeItem = $sel;
        $routed = AvisTreeRouter::handleSelection($DLL, $hTree);
        if (!empty($routed['handled']) && ($routed['kind'] ?? '') === 'db_unit') {
            self::$activeProject = $routed['project'];
            self::$activeUnit = $routed['unit'];
            self::setStatus($DLL, "Editing SQL Unit: {$routed['project']
        }
        /{$routed['unit']
    }
    ");
}

}

}

}

public static function onResize(AvisFormContext $DLL): void {
    $hTree = AvisTree::getActiveTree();
    $hTab = AvisTab::getTabControlHwnd();
    $hSci = AvisRich::getActiveEditor();
    if ($hTree !== 0) {
        $DLL->exec("MoveWindow($hTree, 10, 42, 260, 540, 1)");
    }
    if ($hTab !== 0) {
        $DLL->exec("MoveWindow($hTab, 278, 42, 972, 28, 1)");
    }
    if ($hSci !== 0) {
        AvisRich::resize($DLL, 278, 74, 972, 508, $hSci);
    }
}

public static function saveCurrentUnit(AvisFormContext $DLL): void {
    $ok = AvisRich::saveEditorToSessionDb($DLL, self::$activeProject, self::$activeUnit);
    if ($ok) {
        AvisScintilla::setSavePoint($DLL);
        self::setStatus($DLL, "Saved to SQL: {$self::$activeProject
    }
    /{$self::$activeUnit
}

");
self::appendLog($DLL, "[SQL] Saved unit '{$self::$activeUnit
}

' in project '{$self::$activeProject
}

'.");
}

}

public static function createNewUnit(AvisFormContext $DLL): void {
    $unitName = 'unit_' . (count(AvisSession::loadProjectUnits($DLL, self::$activeProject)) + 1) . '.cpp';
    $template = "#include <windows.h>\r\n\r\nvoid InitModule(void)\r\n{\r\n}\r\n";
    AvisSession::saveProjectUnit($DLL, self::$activeProject, $unitName, $template, 'cpp');
    self::refreshTree($DLL);
    self::openUnit($DLL, self::$activeProject, $unitName);
    self::appendLog($DLL, "[SQL] Created new unit: {$unitName
}

");
}

public static function buildProject(AvisFormContext $DLL, bool $async = false): void {
    self::saveCurrentUnit($DLL);
    self::setStatus($DLL, $async ? "Building {$self::$activeProject
}

on ATDL worker thread..." : "Compiling {$self::$activeProject
}

(x64)...");
$result = AvisDoubleWrap::buildProjectFromDb($DLL, self::$activeProject, $async, 30000);
if (!empty($result['outBinary'])) {
    self::$lastBinary = $result['outBinary'];
}

if ($async) {
    self::appendLog($DLL, "[ATDL] Dispatched async build (Slot #{$result['workerSlot']
}

, Timer #{$result['timerSlot']
}

)");
self::appendLog($DLL, "[CMD] {$result['cmdLine']
}

");
return;
}

self::appendLog($DLL, "[CMD] {$result['cmdLine']
}

");
if (!empty($result['log'])) {
    self::appendLog($DLL, (string)$result['log']);
}

if (!empty($result['ok'])) {
    self::setStatus($DLL, "Build Succeeded -> {$result['outBinary']
}

");
self::appendLog($DLL, "[OK] Output: {$result['outBinary']
}

");
}

else {
    $code = $result['exitCode'] ?? -1;
    self::setStatus($DLL, "Build Failed (Exit Code: {$code
}

)");
self::appendLog($DLL, "[ERROR] Compilation failed with exit code {$code
}

");
}

}

public static function runTarget(AvisFormContext $DLL): void {
    if (self::$lastBinary === '' || !AvisFio::fileExists($DLL, self::$lastBinary)) {
        self::buildProject($DLL, false);
    }
    if (self::$lastBinary === '' || !AvisFio::fileExists($DLL, self::$lastBinary)) {
        self::setStatus($DLL, 'No compiled binary found to run.');
        return;
    }
    $run = AvisDoubleWrap::runBuiltTarget($DLL, self::$lastBinary, '', true);
    if (!empty($run['ok'])) {
        self::setStatus($DLL, "Running PID {$run['pid']
    }
    [GUID: {$run['guid']
}

]");
self::appendLog($DLL, "[RUN] Launched {$self::$lastBinary
}

(PID: {$run['pid']
}

, GUID: {$run['guid']
}

)");
self::refreshTree($DLL);
}

}

public static function closeActiveTab(AvisFormContext $DLL): void {
    $hTab = AvisTab::getTabControlHwnd();
    if ($hTab !== 0 && AvisTab::getCount($DLL, $hTab) > 0) {
        $idx = AvisTab::getCurSel($DLL, $hTab);
        if ($idx >= 0) {
            AvisTab::removeTab($DLL, $idx, $hTab);
            self::refreshTree($DLL);
        }
    }
}

public static function showMatrixStats(AvisFormContext $DLL): void {
    $stats = AvisMatrix::statTrackers($DLL);
    $summary = sprintf(
    'RootLinked=%s | Allocated=%d | Active=%d | Mutations=%d | ATDL=%d | WS2=%d',
    $stats['rootLinked'] ? 'YES' : 'NO',
    $stats['totalAllocated'],
    $stats['activeNodes'],
    $stats['mutations'],
    $stats['atdlActive'],
    $stats['ws2Transfers']
    );
    self::setStatus($DLL, $summary);
    self::appendLog($DLL, '[MATRIX STATS] ' . $summary);
    foreach ($stats['nodes'] as $guid => $node) {
        self::appendLog($DLL, " -> {$guid
    }
    | {$node['namespace']
}

| {$node['alias']
}

[{$node['state']
}

]");
}

self::refreshTree($DLL);
}

public static function openUnit(AvisFormContext $DLL, string $projectName, string $unitName): void {
    self::$activeProject = $projectName;
    self::$activeUnit = $unitName;
    AvisRich::openUnitFromSessionDb($DLL, $projectName, $unitName);
    $lexer = AvisRich::detectLexer($unitName);
    AvisLexilla::applyLexerToRich($DLL, $lexer);
}

public static function refreshTree(AvisFormContext $DLL): void {
    AvisTreeLoader::populateFromSessionDb($DLL, true);
    AvisTreeLoader::appendTrackedObjectsBranch($DLL);
}

public static function setStatus(AvisFormContext $DLL, string $text): void {
    $DLL->setText('lblStatus', $text);
}

public static function appendLog(AvisFormContext $DLL, string $line): void {
    $current = $DLL->getText('txtBuildLog');
    $updated = ($current === '') ? $line : ($current . "\r\n" . $line);
    if (strlen($updated) > 28000) {
        $updated = substr($updated, -24000);
    }
    $DLL->setText('txtBuildLog', $updated);
}

public static function disconnect(AvisFormContext $DLL): void {
    AvisDoubleWrap::shutdownFullStack($DLL);
}

}
