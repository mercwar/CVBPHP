<?php
class AvisStudioBuilder {
    private static string $lastBinary = '';
    public static function buildProject(AvisFormContext $DLL, bool $async = false): void {
        $project = AvisStudioWorkspace::getActiveProject();
        AvisStudioWorkspace::saveCurrentUnit($DLL);
        AvisStudioConnector::setStatus(
        $DLL,
        $async ? "Building {$project
    }
    on ATDL worker thread..." : "Compiling {$project
}

(x64)..."
);
$result = AvisDoubleWrap::buildProjectFromDb($DLL, $project, $async, 30000);
if (!empty($result['outBinary'])) {
    self::$lastBinary = $result['outBinary'];
}

if ($async) {
    AvisStudioConnector::appendLog($DLL, "[ATDL] Dispatched async build (Slot #{$result['workerSlot']
}

, Timer #{$result['timerSlot']
}

)");
AvisStudioConnector::appendLog($DLL, "[CMD] {$result['cmdLine']
}

");
return;
}

AvisStudioConnector::appendLog($DLL, "[CMD] {$result['cmdLine']
}

");
if (!empty($result['log'])) {
    AvisStudioConnector::appendLog($DLL, (string)$result['log']);
}

if (!empty($result['ok'])) {
    AvisStudioConnector::setStatus($DLL, "Build Succeeded -> {$result['outBinary']
}

");
AvisStudioConnector::appendLog($DLL, "[OK] Output: {$result['outBinary']
}

");
}

else {
    $code = $result['exitCode'] ?? -1;
    AvisStudioConnector::setStatus($DLL, "Build Failed (Exit Code: {$code
}

)");
AvisStudioConnector::appendLog($DLL, "[ERROR] Compilation failed with exit code {$code
}

");
}

}

public static function runTarget(AvisFormContext $DLL): void {
    if (self::$lastBinary === '' || !AvisFio::fileExists($DLL, self::$lastBinary)) {
        self::buildProject($DLL, false);
    }
    if (self::$lastBinary === '' || !AvisFio::fileExists($DLL, self::$lastBinary)) {
        AvisStudioConnector::setStatus($DLL, 'No compiled binary found to run.');
        return;
    }
    $run = AvisDoubleWrap::runBuiltTarget($DLL, self::$lastBinary, '', true);
    if (!empty($run['ok'])) {
        AvisStudioConnector::setStatus($DLL, "Running PID {$run['pid']
    }
    [GUID: {$run['guid']
}

]");
AvisStudioConnector::appendLog($DLL, "[RUN] Launched " . self::$lastBinary . " (PID: {$run['pid']
}

, GUID: {$run['guid']
}

)");
AvisStudioWorkspace::refreshTree($DLL);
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
    AvisStudioConnector::setStatus($DLL, $summary);
    AvisStudioConnector::appendLog($DLL, '[MATRIX STATS] ' . $summary);
    foreach ($stats['nodes'] as $guid => $node) {
        AvisStudioConnector::appendLog($DLL, " -> {$guid
    }
    | {$node['namespace']
}

| {$node['alias']
}

[{$node['state']
}

]");
}

AvisStudioWorkspace::refreshTree($DLL);
}

}
