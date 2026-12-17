<?php
$avisRoot = 'C:\Mercwar-AI\dc2win\dc2win_bk\AVIS\v1.2';
if (is_dir(dirname(__DIR__) . '\dll\projects')) {
    $avisRoot = dirname(__DIR__);
} elseif (is_dir(__DIR__ . '\dll\projects')) {
    $avisRoot = __DIR__;
}

$extDir       = $avisRoot . '\ext';
$projectsRoot = $avisRoot . '\dll\projects';
$outDir       = $avisRoot . '\dll\master_out';
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

$cbord = FFI::cdef("
    int      CbordGetConst(const char* name, intptr_t* outVal);
    intptr_t CbordExec(const char* expr);
", $extDir . '\cbord.dll');

// 1. Initialize Win32 Common Controls (ICC_PROGRESS_CLASS = 0x00000020)
$cbord->CbordExec('LoadLibraryA("comctl32.dll")');
$iccBuf    = $cbord->new("uint32_t[2]");
$iccBuf[0] = 8;
$iccBuf[1] = 0x20;
$iccPtr    = (int)$cbord->cast("intptr_t", FFI::addr($iccBuf))->cdata;
$cbord->CbordExec("InitCommonControlsEx($iccPtr)");

// 2. Register host window class
$hInst       = (int)$cbord->CbordExec('GetModuleHandleA(0)');
$hArrow      = (int)$cbord->CbordExec('LoadCursorA(0, 32512)');
$hUser32     = (int)$cbord->CbordExec('GetModuleHandleA("user32.dll")');
$pDefWndProc = (int)$cbord->CbordExec("GetProcAddress($hUser32, \"DefWindowProcA\")");

$clsName = "AVIS_BUILD_PROG\0";
$clsBuf  = $cbord->new("char[" . strlen($clsName) . "]");
FFI::memcpy($clsBuf, $clsName, strlen($clsName));
$clsPtr  = (int)$cbord->cast("intptr_t", FFI::addr($clsBuf))->cdata;

$wcx    = $cbord->new("uint8_t[80]");
$wcxPtr = (int)$cbord->cast("intptr_t", FFI::addr($wcx))->cdata;
$cbord->cast("uint32_t*", FFI::addr($wcx[0]))[0]  = 80;
$cbord->cast("uint32_t*", FFI::addr($wcx[4]))[0]  = 3;
$cbord->cast("intptr_t*", FFI::addr($wcx[8]))[0]  = $pDefWndProc;
$cbord->cast("intptr_t*", FFI::addr($wcx[24]))[0] = $hInst;
$cbord->cast("intptr_t*", FFI::addr($wcx[40]))[0] = $hArrow;
$cbord->cast("intptr_t*", FFI::addr($wcx[48]))[0] = 6;
$cbord->cast("intptr_t*", FFI::addr($wcx[64]))[0] = $clsPtr;
$cbord->CbordExec("RegisterClassExA($wcxPtr)");

// 3. Create Main Progress Window + Progress Bar + Scrolling Log Box
$hMain   = (int)$cbord->CbordExec('CreateWindowExA(0, "AVIS_BUILD_PROG", "AVIS Export & RC Builder - Scanning...", 0x10CF0000, 220, 160, 700, 480, 0, 0, ' . $hInst . ', 0)');
$hProg   = (int)$cbord->CbordExec('CreateWindowExA(0, "msctls_progress32", "", 0x50000001, 15, 15, 655, 24, ' . $hMain . ', 101, ' . $hInst . ', 0)');
$hLogBox = (int)$cbord->CbordExec('CreateWindowExA(0x200, "EDIT", "", 0x50300844, 15, 48, 655, 380, ' . $hMain . ', 102, ' . $hInst . ', 0)');

$cbord->CbordExec("ShowWindow($hMain, 5)");
$cbord->CbordExec("UpdateWindow($hMain)");

$msgBuf  = $cbord->new("uint8_t[48]");
$msgPtr  = (int)$cbord->cast("intptr_t", FFI::addr($msgBuf))->cdata;
$logText = "";

$pumpUI = function() use ($cbord, $msgPtr) {
    while ($cbord->CbordExec("PeekMessageA($msgPtr, 0, 0, 0, 1)") > 0) {
        $cbord->CbordExec("TranslateMessage($msgPtr)");
        $cbord->CbordExec("DispatchMessageA($msgPtr)");
    }
};

// 4. Recursively discover all nested .def and .h files per top-level project
$projects = [
    'avis_new_mod', 'box', 'btn', 'cbord', 'chm', 'console', 'csv',
    'dll', 'dos', 'fio', 'ini', 'json', 'lex', 'msvc', 'msvcex',
    'php', 'reg', 'root', 'sql', 'tab', 'test', 'tracker', 'tree',
    'win32', 'ws2', 'wv2', 'xml'
];

$defWorkList  = []; // Each item: ['proj' => ..., 'def' => ..., 'rel' => ..., 'dir' => ...]
$hdrCache     = []; // Cache flattened headers per folder + project root
$totalDefWork = 0;

foreach ($projects as $proj) {
    $projDir = $projectsRoot . '\\' . $proj;
    if (!is_dir($projDir)) continue;

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($projDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        if (strtolower($file->getExtension()) === 'def') {
            $fullDef = $file->getPathname();
            $relPath = substr($fullDef, strlen($projectsRoot) + 1);
            $defWorkList[] = [
                'proj' => $proj,
                'def'  => $fullDef,
                'rel'  => $relPath,
                'dir'  => $file->getPath(),
                'root' => $projDir,
            ];
            $totalDefWork++;
        }
    }
}

$totalSteps = max(1, $totalDefWork + 3); // Every nested .def file + CSV + Manifest + rc.exe
$cbord->CbordExec("SendMessageA($hProg, 0x0406, 0, $totalSteps)"); // PBM_SETRANGE32

$updateProgress = function(int $pos, string $line) use ($cbord, $hMain, $hProg, $hLogBox, $totalSteps, $pumpUI, &$logText) {
    $cbord->CbordExec("SendMessageA($hProg, 0x0402, $pos, 0)"); // PBM_SETPOS

    $pct   = (int)min(100, round(($pos / $totalSteps) * 100));
    $title = "AVIS Export & RC Builder [{$pct}%] ({$pos}/{$totalSteps})";
    $cbord->CbordExec('SetWindowTextA(' . $hMain . ', "' . $title . '")');

    $logText .= $line . "\r\n";
    $len = strlen($logText) + 1;
    $buf = $cbord->new("char[$len]");
    FFI::memcpy($buf, $logText . "\0", $len);
    $ptr = (int)$cbord->cast("intptr_t", FFI::addr($buf))->cdata;

    $cbord->CbordExec("SendMessageA($hLogBox, 0x000C, 0, $ptr)"); // WM_SETTEXT
    $cbord->CbordExec("SendMessageA($hLogBox, 0x00B1, $len, $len)"); // EM_SETSEL
    $cbord->CbordExec("SendMessageA($hLogBox, 0x00B7, 0, 0)"); // EM_SCROLLCARET

    $pumpUI();
};

// Helper to recursively collect and flatten all .h files under a project folder (cached)
$getFlattenedHeaders = function(string $projRoot) use (&$hdrCache): string {
    if (isset($hdrCache[$projRoot])) {
        return $hdrCache[$projRoot];
    }

    $hdrText = '';
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($projRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'h') {<?php
$root   = '.';
$ext    = $root . '\ext';
$boxDir = $root . '\dll\projects\box';
$script = $root . '\build_exports_csv.php';

// 1. Check or compile avis_box.dll
if (!file_exists($ext . '\avis_box.dll')) {
    $vcvars  = '';
    $progDirs = array_filter([
        getenv('ProgramFiles'),
        getenv('ProgramFiles(x86)'),
    ]);

    foreach ($progDirs as $pf) {
        foreach (['2022', '2019', '2017'] as $ver) {
            foreach (['Community', 'Professional', 'Enterprise', 'BuildTools'] as $ed) {
                $cand = $pf . "\\Microsoft Visual Studio\\{$ver}\\{$ed}\\VC\\Auxiliary\\Build\\vcvars64.bat";
                if (file_exists($cand)) {
                    $vcvars = $cand;
                    break 3;
                }
            }
        }
    }

    $objBox = $ext . '\obj_box';
    if (!is_dir($objBox)) {
        mkdir($objBox, 0777, true);
    }

    $clCmd = 'cl /nologo /LD /MD /O2 /W3 /DAVIS_BOX_EXPORTS'
           . ' /I"' . $root . '\dll\projects\root"'
           . ' "' . $boxDir . '\*.c"'
           . ' /Fo"' . $objBox . '\\"'
           . ' /Fe"' . $ext . '\avis_box.dll"'
           . ' user32.lib gdi32.lib comctl32.lib';

    $fullBuild = ($vcvars !== '')
        ? 'cmd /c "call "' . $vcvars . '" >nul 2>&1 && ' . $clCmd . '"'
        : 'cmd /c "' . $clCmd . '"';

    exec($fullBuild, $out, $buildRc);
    if ($buildRc !== 0 || !file_exists($ext . '\avis_box.dll')) {
        $errTxt = "Failed to compile avis_box.dll (exit {$buildRc}):\n" . implode("\n", $out);
        pclose(popen('start "" rundll32.exe "' . $ext . '\cbord.dll",API MessageBoxA(0, "' . addslashes($errTxt) . '", "AVIS Build Error", 16)', 'r'));
        exit(1);
    }
}

// 2. Verify target PHP script exists
if (!file_exists($script)) {
    pclose(popen('start "" rundll32.exe "' . $ext . '\cbord.dll",API MessageBoxA(0, "Missing PHP script: ' . addslashes($script) . '", "AVIS Error", 16)', 'r'));
    exit(1);
}

// 3. Execute build_exports_csv.php inside ext\ directory
$prevDir = getcwd();
chdir($ext);

$phpLocal    = '.\php.exe';
$childScript = '..\build_exports_csv.php';

if (file_exists($phpLocal)) {
    $runCmd = '"' . $phpLocal . '" -d extension=php_ffi.dll "' . $childScript . '"';
} else {
    $runCmd = 'php.exe -d extension=php_ffi.dll "' . $childScript . '"';
}

exec($runCmd . ' 2>&1', $runOut, $rc);
chdir($prevDir);

if ($rc !== 0) {
    $errMsg = "Script exited with code {$rc}:\n" . implode("\n", array_slice($runOut, 0, 20));
    pclose(popen('start "" rundll32.exe "' . $ext . '\cbord.dll",API MessageBoxA(0, "' . addslashes($errMsg) . '", "AVIS Script Error", 16)', 'r'));
    exit($rc);
}

exit(0);
