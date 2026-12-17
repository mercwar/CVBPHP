<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\core\AvisBoot.php
require_once __DIR__ . '\AvisTracker.php';
require_once __DIR__ . '\AvisRoot.php';
require_once __DIR__ . '\AvisFio.php';
require_once __DIR__ . '\AvisDosWin.php';

function avis_boot_show_box(object $DLL, string $title, string $summary, string $details, string $file = '', int $line = 1): int
{
    $boxPath = $DLL->extDir . '\avis_box.dll';
    if (!is_file($boxPath)) return 0;

    if (empty($DLL->boxFfi)) {
        $DLL->boxFfi = FFI::cdef('
            typedef uint16_t AVIS_WCHAR;
            int AvisBox_IsReady(void);
            int AvisBox_ShowReportW(const AVIS_WCHAR* wTitle, const AVIS_WCHAR* wFilePath, int lineNum, const AVIS_WCHAR* wMessage, const AVIS_WCHAR* wStackTrace);
        ', $boxPath);
    }

    if ($DLL->boxFfi->AvisBox_IsReady() === 0) {
        return 0;
    }

    $toWideBuf = function (string $s) {
        $chars = unpack('C*', $s) ?: [];
        $chars[] = 0;
        $raw = pack('v*', ...$chars);
        $buf = FFI::new('uint16_t[' . count($chars) . ']');
        FFI::memcpy($buf, $raw, strlen($raw));
        return $buf;
    };

    $wTitle   = $toWideBuf($title);
    $wFile    = $toWideBuf($file !== '' ? $file : $DLL->avisFile);
    $wSummary = $toWideBuf($summary);
    $wDetails = $toWideBuf($details);

    return (int)$DLL->boxFfi->AvisBox_ShowReportW($wTitle, $wFile, $line, $wSummary, $wDetails);
}

// Reusable batch DLL loader: accepts any list of DLL filenames or full paths
// If $baseDir is empty, Windows searches System32 / PATH / SetDllDirectoryA(extDir) automatically
function avis_boot_load_dlls(object $DLL, array $dllFiles, string $baseDir = ''): array
{
    $loaded = [];
    foreach ($dllFiles as $key => $item) {
        if (str_contains($item, '=')) {
            [$alias, $target] = explode('=', $item, 2);
        } else {
            $alias  = is_string($key) ? $key : pathinfo($item, PATHINFO_FILENAME);
            $target = $item;
        }

        if (!str_ends_with(strtolower($target), '.dll')) {
            $target .= '.dll';
        }

        $hasDir  = str_contains($target, '\\') || str_contains($target, '/');
        $dllPath = (!$hasDir && $baseDir !== '') ? (rtrim($baseDir, '\\/') . '\\' . $target) : $target;

        $hMod = avis_boot_load_dll($DLL, $alias, $dllPath);
        if ($hMod !== 0) {
            $loaded[$alias] = $hMod;
        }
    }
    return $loaded;
}

function avis_boot_load_dll(object $DLL, string $alias, string $dllPath): int
{
    if (!empty($DLL->handles[$alias])) return $DLL->handles[$alias];

    $hasDir = str_contains($dllPath, '\\') || str_contains($dllPath, '/');
    if ($hasDir && !is_file($dllPath)) {
        avis_boot_log_error($DLL, 'DLL_NOT_FOUND', "DLL file not found: {$dllPath}", ['alias' => $alias], __FILE__, __LINE__);
        return 0;
    }

    $hMod = ($DLL->exec)('LoadLibraryA("' . addslashes($dllPath) . '")');
    if ($hMod === 0) {
        avis_boot_log_error($DLL, 'DLL_LOAD_FAILED', "LoadLibraryA failed for {$alias}", ['path' => $dllPath], __FILE__, __LINE__);
        return 0;
    }

    $DLL->handles[$alias] = $hMod;

    // If tracker is already active, immediately record dynamically added DLLs into FG_NS_MODS
    if ($DLL->tracker !== null) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_MODS, $slotId, 'DLL_' . $alias, $hMod, $dllPath);
    }

    return $hMod;
}

function avis_boot_init(object $params): object
{
    if (!is_dir($params->dataDir)) mkdir($params->dataDir, 0777, true);
    if (!is_dir($params->modsDir)) mkdir($params->modsDir, 0777, true);

    $cbord = FFI::cdef("
        int      CbordGetConst(const char* name, intptr_t* outVal);
        intptr_t CbordExec(const char* expr);
    ", $params->cbordPath);

    $cbord->CbordExec('SetDllDirectoryA("' . addslashes($params->extDir) . '")');

    $DLL = new stdClass();
    $DLL->params     = $params;
    $DLL->cbord      = $cbord;
    $DLL->u32        = !empty($params->bindUser32) ? FFI::cdef($params->user32Cdef, 'user32.dll') : null;
    $DLL->boxFfi     = null;
    $DLL->coreDir    = $params->coreDir;
    $DLL->ideDir     = $params->ideDir;
    $DLL->dataDir    = $params->dataDir;
    $DLL->modsDir    = $params->modsDir;
    $DLL->extDir     = $params->extDir;
    $DLL->cbordPath  = $params->cbordPath;
    $DLL->avisFile   = $params->avisFile;
    $DLL->baseName   = $params->baseName;
    $DLL->nativeRoot = '';
    $DLL->workDir    = '';
    $DLL->handles    = [];
    $DLL->errors     = [];
    $DLL->vars       = [];
    $DLL->cdata      = [];
    $DLL->tracker    = null;

    $DLL->exec = fn(string $expr): int => (int)$DLL->cbord->CbordExec($expr);
    $DLL->call = fn(string $fn, string $args = ''): int => (int)$DLL->cbord->CbordExec($args === '' ? "{$fn}()" : "{$fn}({$args})");

    // 1. Load passed extension DLL filenames & Windows system DLL filenames
    avis_boot_load_dlls($DLL, $params->dllFiles ?? [], $params->extDir);
    avis_boot_load_dlls($DLL, $params->winDlls ?? [], '');

    // 2. Load any extra CLI DLL filenames passed on command line
    $cliDlls = array_slice($params->cliArgs ?? [], 2);
    if (!empty($cliDlls)) {
        avis_boot_load_dlls($DLL, $cliDlls, '');
    }

    // 3. Initialize native tracker, session root, DOS session & Win32 kernel info
    avis_tracker_init($DLL, $params->baseName);
    avis_root_bind_session($DLL);
    avis_dos_bind_session($DLL);
    avis_win_kernel_info($DLL);

    // 4. Show boot report in avis_box.dll
    if (!empty($params->showBootBox)) {
        $loadedCount = count($DLL->handles);
        $trackedCnt  = count($DLL->tracker->entries);
        $pastCnt     = count($DLL->tracker->past);
        $summary     = "SUCCESS | DLLs: {$loadedCount} | Tracked: {$trackedCnt} | WorkDir: {$DLL->workDir} | Past Sessions: {$pastCnt}";
        avis_boot_show_box($DLL, 'AVIS IDE + Root Tracker Ready', $summary, avis_boot_errors_json($DLL), __FILE__, __LINE__);
    }

    return $DLL;
}

function avis_boot_log_error(object $DLL, string $code, string $message, array $context = [], string $file = '', int $line = 0): void
{
    $DLL->errors[] = [
        'ok'        => false,
        'code'      => $code,
        'message'   => $message,
        'file'      => $file !== '' ? $file : $DLL->avisFile,
        'line'      => $line !== 0 ? $line : 1,
        'context'   => $context,
        'timestamp' => date('c')
    ];
}

function avis_boot_errors_json(object $DLL): string
{
    return json_encode([
        'ok'      => empty($DLL->errors),
        'count'   => count($DLL->errors),
        'avis'    => $DLL->avisFile,
        'workDir' => $DLL->workDir,
        'errors'  => $DLL->errors
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}

function avis_boot_run(object $DLL): void
{
    foreach (glob($DLL->modsDir . '\*.php') ?: [] as $modPhp) {
        require_once $modPhp;
    }

    $codeFile = $DLL->ideDir . '\\' . $DLL->baseName . '.code.php';
    if (is_file($codeFile)) require $codeFile;

    if ($DLL->tracker !== null) avis_tracker_save($DLL);

    $json = avis_boot_errors_json($DLL);
    file_put_contents($DLL->dataDir . '\boot_errors.json', $json);

    if (!empty($DLL->errors)) {
        $first = $DLL->errors[0];
        avis_boot_show_box($DLL, 'AVIS IDE Error Report', "[{$first['code']}] {$first['message']}", $json, $first['file'], $first['line']);
    }
}
