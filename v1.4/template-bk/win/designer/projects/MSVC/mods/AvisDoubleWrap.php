<?php
class AvisDoubleWrap {
    private static array $guidIndex = [];
    /**
    * Boots the entire CVBPHP runtime stack, binds every subsystem to a Hi-Low GUID,
    * and initializes the MSVC x64 compiler toolchain.
    */
    public static function bootFullStack(
    AvisFormContext $DLL,
    string $userName = 'developer',
    string $workspaceName = 'msvc_studio'
    ): array {
        if (class_exists('CYHYBox')) {
            CYHYBox::attachErrorHandler($DLL, 'CYHY Matrix Guard');
        }
        if (class_exists('AvisTracker')) {
            AvisTracker::initEngine($DLL);
            AvisTracker::createTrackedRoot($DLL, 1);
        }
        // 1. Root & Environment GUID
        $rootDir = class_exists('AvisRoot') ? AvisRoot::getRootDir($DLL) : '';
        $workDir = class_exists('AvisRoot') ? AvisRoot::getWorkDir($DLL) : '';
        self::$guidIndex['root'] = AvisMatrix::bindGuid(
        $DLL,
        AvisMatrix::HI_ROOT,
        AvisTracker::NS_MODS,
        'sdk.root',
        ['rootDir' => $rootDir, 'workDir' => $workDir, 'hwnd' => (int)$DLL->win->hwnd]
        );
        // 2. Session & SQL Database Project Store GUID
        if (class_exists('AvisSql') && class_exists('AvisSession')) {
            AvisSql::init($DLL);
            AvisSession::loginUser($DLL, $userName);
            AvisSession::switchWorkspace($DLL, $workspaceName, 'msvc_projects.db');
            AvisSession::initProjectStore($DLL);
            self::$guidIndex['session'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_STORAGE,
            AvisTracker::NS_MODS,
            'sql.session',
            ['user' => $userName, 'workspace' => $workspaceName]
            );
        }
        // 3. Kernel Apartment, Threading & Winsock2 GUID
        if (class_exists('Atdl')) {
            Atdl::init($DLL, Atdl::APT_STA);
            self::$guidIndex['kernel'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_KERNEL,
            AvisTracker::NS_KERN,
            'kernel.atdl',
            ['tid' => Atdl::getApartmentThreadId($DLL)]
            );
        }
        if (class_exists('AvisWs2')) {
            AvisWs2::init($DLL);
            self::$guidIndex['net'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_WEB,
            AvisTracker::NS_KERN,
            'net.ws2',
            ['ready' => AvisWs2::isReady($DLL)]
            );
        }
        // 4. Fully Operational MSVC x64 Toolchain GUID
        $msvcReady = false;
        $vsInstall = '';
        $clPath = '';
        if (class_exists('AvisMsvc')) {
            $msvcReady = AvisMsvc::isReady($DLL) && AvisMsvc::initX64($DLL);
            $vsInstall = AvisMsvc::findVsInstall($DLL);
            $clPath = AvisMsvc::getToolPath($DLL, 'cl.exe');
            self::$guidIndex['msvc'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_MSVC,
            AvisTracker::NS_MODS,
            'toolchain.msvc.x64',
            [
            'ready' => $msvcReady,
            'vsInstall' => $vsInstall,
            'clPath' => $clPath,
            ]
            );
        }
        if (class_exists('MercG')) {
            MercG::setCookie($DLL, 'matrix_boot_guid', self::$guidIndex['root']['guid'], 'msvc');
            MercG::setCookie($DLL, 'msvc_cl_path', $clPath, 'msvc');
        }
        return self::$guidIndex;
    }
    /**
    * Mounts dynamic UI surfaces (TreeView + TabControl + Scintilla Editor) onto the form
    * and binds each HWND to its own Hi-Low GUID in the matrix.
    */
    public static function mountStudioSurfaces(
    AvisFormContext $DLL,
    int $x = 12,
    int $y = 82,
    int $width = 1348,
    int $height = 530
    ): array {
        $treeW = 268;
        $tabH = 30;
        $sciX = $x + $treeW + 8;
        $sciW = max(200, $width - $treeW - 8);
        $sciY = $y + $tabH + 4;
        $sciH = max(150, $height - $tabH - 4);
        $hTree = (int)($DLL->handles['tvProject'] ?? 0);
        if ($hTree !== 0 && class_exists('AvisTree')) {
            AvisTree::setActiveTree($hTree);
            self::$guidIndex['ui.tree'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_UI,
            AvisTracker::NS_WINS,
            'ui.treeview',
            ['hwnd' => $hTree]
            );
        }
        $hTab = 0;
        if (class_exists('AvisTab')) {
            $hTab = AvisTab::create($DLL, 1060, $sciX, $y, $sciW, $tabH, true);
            self::$guidIndex['ui.tab'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_UI,
            AvisTracker::NS_WINS,
            'ui.tabcontrol',
            ['hwnd' => $hTab]
            );
        }
        $hSci = 0;
        if (class_exists('AvisRich')) {
            $hSci = AvisRich::create($DLL, 1061, $sciX, $sciY, $sciW, $sciH, 'cpp', true, 11, true);
            if ($hSci !== 0 && class_exists('AvisLexilla')) {
                AvisLexilla::applyLexerToRich($DLL, 'cpp', $hSci);
            }
            self::$guidIndex['ui.rich'] = AvisMatrix::bindGuid(
            $DLL,
            AvisMatrix::HI_UI,
            AvisTracker::NS_WINS,
            'ui.scintilla',
            ['hwnd' => $hSci]
            );
        }
        return [
        'hTree' => $hTree,
        'hTab' => $hTab,
        'hSci' => $hSci,
        ];
    }
    /**
    * Fully operational MSVC compiler pipeline:
    * Pulls all project units from AvisSession SQL DB, stages them into a build directory,
    * invokes x64 cl.exe / link.exe via AvisMsvc, and updates the MSVC Hi-Low GUID telemetry.
    */
    public static function buildProjectFromDb(
    AvisFormContext $DLL,
    string $projectName,
    bool $asyncThreaded = false,
    int $timeoutMs = 30000
    ): array {
        $meta = AvisSession::loadProjectMeta($DLL, $projectName);
        $units = AvisSession::loadProjectUnits($DLL, $projectName);
        if ($meta === null || empty($units)) {
            return ['ok' => false, 'log' => "Project '{$projectName
        }
        ' has no metadata or source units in SQL."];
    }
    $rootNode = self::$guidIndex['root'] ?? null;
    $baseWork = $rootNode['meta']['workDir'] ?? AvisRoot::getWorkDir($DLL);
    $buildDir = AvisRoot::makePath($DLL, $baseWork, 'build_' . $projectName);
    AvisRoot::ensureDir($DLL, $buildDir);
    $sourceFiles = [];
    $rcFiles = [];
    $defFile = '';
    foreach ($units as $unit) {
        $uName = (string)($unit['unit_name'] ?? '');
        $code = (string)($unit['source_code'] ?? '');
        if ($uName === '') {
            continue;
        }
        $stagedPath = AvisRoot::makePath($DLL, $buildDir, $uName);
        AvisFio::writeAllUtf8($DLL, $stagedPath, $code);
        $ext = strtolower(pathinfo($uName, PATHINFO_EXTENSION));
        if ($ext === 'c' || $ext === 'cpp' || $ext === 'cxx') {
            $sourceFiles[] = '"' . $stagedPath . '"';
        }
        elseif ($ext === 'rc') {
            $rcFiles[] = $stagedPath;
        }
        elseif ($ext === 'def') {
            $defFile = $stagedPath;
        }
    }
    $targetType = strtolower((string)($meta['target_type'] ?? 'exe'));
    $flags = (string)($meta['compiler_flags'] ?? '/nologo /O2 /W3 /MD');
    $libs = (string)($meta['linker_libs'] ?? 'user32.lib kernel32.lib');
    $outExt = ($targetType === 'dll') ? '.dll' : '.exe';
    $outBinary = AvisRoot::makePath($DLL, $buildDir, $projectName . $outExt);
    $resArgs = [];
    foreach ($rcFiles as $rcPath) {
        $resPath = preg_replace('/\.rc$/i', '.res', $rcPath);
        AvisMsvc::execTool($DLL, "rc.exe /nologo /fo \"{$resPath
    }
    \" \"{$rcPath
}

\"", $buildDir);
if (AvisFio::fileExists($DLL, $resPath)) {
    $resArgs[] = '"' . $resPath . '"';
}

}

$ldFlag = ($targetType === 'dll') ? '/LD' : '';
$defArg = ($defFile !== '') ? "/DEF:\"{$defFile
}

\"" : '';
$srcList = implode(' ', array_merge($sourceFiles, $resArgs));
$cmdLine = trim("cl.exe {$flags
}

{$ldFlag
}

{$srcList
}

{$defArg
}

{$libs
}

/Fe:\"{$outBinary
}

\"");
if ($asyncThreaded && class_exists('AtdlScheduler')) {
    $task = AtdlScheduler::runThreadedTask($DLL, $cmdLine, $timeoutMs, $buildDir);
    if (isset(self::$guidIndex['msvc'])) {
        AvisMatrix::mutateGuid($DLL, self::$guidIndex['msvc']['guid'], [
        'lastProject' => $projectName,
        'workerSlot' => $task['workerSlot'],
        'timerSlot' => $task['timerSlot'],
        'outBinary' => $outBinary,
        ], 'BUILDING_ASYNC');
    }
    return [
    'ok' => true,
    'async' => true,
    'workerSlot' => $task['workerSlot'],
    'timerSlot' => $task['timerSlot'],
    'outBinary' => $outBinary,
    'cmdLine' => $cmdLine,
    ];
}

$log = AvisMsvc::execTool($DLL, $cmdLine, $buildDir);
$exitCode = AvisMsvc::getLastExitCode($DLL);
$success = ($exitCode === 0 && AvisFio::fileExists($DLL, $outBinary));
if (isset(self::$guidIndex['msvc'])) {
    AvisMatrix::mutateGuid($DLL, self::$guidIndex['msvc']['guid'], [
    'lastProject' => $projectName,
    'lastExit' => $exitCode,
    'outBinary' => $outBinary,
    ], $success ? 'BUILD_OK' : 'BUILD_FAILED');
}

return [
'ok' => $success,
'async' => false,
'exitCode' => $exitCode,
'outBinary' => $outBinary,
'cmdLine' => $cmdLine,
'log' => $log,
];
}

/**
* Launches the last built target binary under AvisMsvcEx debug supervision
* and binds the running PID to a Hi-Low GUID.
*/
public static function runBuiltTarget(
AvisFormContext $DLL,
string $exePath,
string $args = '',
bool $debugMode = true
): array {
    $pid = AvisMsvcEx::launchTarget($DLL, $exePath, $args, dirname($exePath), $debugMode);
    $guidNode = null;
    if ($pid > 0) {
        $guidNode = AvisMatrix::bindGuid(
        $DLL,
        AvisMatrix::HI_MSVC,
        AvisTracker::NS_KERN,
        'target.pid.' . $pid,
        ['pid' => $pid, 'exePath' => $exePath, 'debugMode' => $debugMode]
        );
        self::$guidIndex['lastTarget'] = $guidNode;
    }
    return [
    'ok' => $pid > 0,
    'pid' => $pid,
    'guid' => $guidNode['guid'] ?? '',
    ];
}

/**
* Non-blocking tick heartbeat for Form_Tick(): sweeps ATDL timeouts, polls Winsock2 transfers,
* and captures live AvisMsvcEx debug output.
*/
public static function tickHeartbeat(AvisFormContext $DLL): array {
    $events = [
    'atdlCompleted' => [],
    'ws2Completed' => [],
    'debugLog' => '',
    ];
    if (class_exists('AtdlScheduler')) {
        $events['atdlCompleted'] = AtdlScheduler::pollCompleted($DLL, true);
    }
    if (class_exists('AvisWs2')) {
        $events['ws2Completed'] = AvisWs2::pollActiveTransfers($DLL);
    }
    if (class_exists('AvisMsvcEx') && AvisMsvcEx::isRunning($DLL)) {
        $events['debugLog'] = AvisMsvcEx::readDebugLog($DLL);
    }
    return $events;
}

/**
* Cleanly shuts down all double-wrapped subsystems and releases every Hi-Low GUID.
*/
public static function shutdownFullStack(AvisFormContext $DLL): void {
    if (class_exists('AvisMsvcEx')) {
        AvisMsvcEx::stopTarget($DLL);
    }
    if (class_exists('AvisMsvc')) {
        AvisMsvc::shutdown($DLL);
    }
    if (class_exists('AvisWv2Headless')) {
        AvisWv2Headless::shutdownAll($DLL);
    }
    if (class_exists('DarkComHeadless')) {
        DarkComHeadless::shutdown($DLL);
    }
    if (class_exists('AvisWs2')) {
        AvisWs2::cleanup($DLL);
    }
    if (class_exists('Dc2Ws2')) {
        Dc2Ws2::cleanup($DLL);
    }
    if (class_exists('AvisPhp')) {
        AvisPhp::shutdownApp($DLL);
    }
    if (class_exists('Atdl')) {
        Atdl::shutdown($DLL);
    }
    if (class_exists('AvisSession')) {
        AvisSession::logout($DLL);
    }
    if (class_exists('AvisSql')) {
        AvisSql::shutdown($DLL);
    }
    AvisMatrix::clearAll($DLL);
    self::$guidIndex = [];
    if (class_exists('AvisTracker')) {
        AvisTracker::shutdownEngine($DLL);
    }
}

public static function getGuidIndex(): array {
    return self::$guidIndex;
}

}
