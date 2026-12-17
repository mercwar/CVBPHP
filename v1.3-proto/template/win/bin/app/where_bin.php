<?php
/**
 * V1.3\template\win\bin\app\where_bin.php
 * Resolves, redirects, and loads compiled .bin modules from the V1.3\template\win\bin\app mirror.
 * CLI Usage: avis where_bin.php wher bin <name_avis_or_bin_or_php_only> [-c] [-n]
 */

define('AVIS_BIN_APP_DIR', __DIR__);
define('AVIS_WIN_ROOT_DIR', dirname(__DIR__, 2)); // V1.3\template\win

/**
 * Computes the mirrored .bin output path inside V1.3\template\win\bin\app\
 * so any .bin compilation redirects straight into the bin\app mirror.
 */
function avis_bin_mirror_path(string $target): string {
    $norm = str_replace('/', '\\', trim($target));
    $info = pathinfo($norm);
    $base = $info['filename'] ?? '';
    $dir  = $info['dirname'] ?? '.';

    if ($base === '') {
        return '';
    }

    $subPath = '';
    if ($dir !== '.' && $dir !== '') {
        $winRoot = rtrim(AVIS_WIN_ROOT_DIR, '\\') . '\\';
        $binRoot = rtrim(AVIS_BIN_APP_DIR, '\\') . '\\';

        if (stripos($dir . '\\', $binRoot) === 0) {
            $subPath = trim(substr($dir . '\\', strlen($binRoot)), '\\');
        } elseif (stripos($dir . '\\', $winRoot) === 0) {
            $rel = trim(substr($dir . '\\', strlen($winRoot)), '\\');
            // Strip leading "apps\" or "projects\" if present so it mirrors cleanly under bin\app\
            $rel = preg_replace('/^(apps|projects|designer)\\\\?/i', '', $rel);
            $subPath = $rel;
        } else {
            // Preserve relative subfolder name (e.g. MyFirstApp\MyFirstApp.avis -> bin\app\MyFirstApp\MyFirstApp.bin)
            $subPath = trim($dir, '.\\');
        }
    }

    $mirrorDir = AVIS_BIN_APP_DIR . ($subPath !== '' ? '\\' . $subPath : '');
    if (!is_dir($mirrorDir)) {
        @mkdir($mirrorDir, 0777, true);
    }

    return $mirrorDir . '\\' . $base . '.bin';
}

/**
 * Checks if a compiled .bin exists in V1.3\template\win\bin\app\ (or alongside source).
 * Loads the .bin via avis_load_bin() unless -c or -n is set.
 */
function avis_where_bin(string $target, bool $forceCompile = false, bool $noBin = false, ?callable $compileCallback = null): mixed {
    $norm = str_replace('/', '\\', trim($target));
    $info = pathinfo($norm);
    $dir  = ($info['dirname'] ?? '.') !== '.' ? rtrim($info['dirname'], '\\') : getcwd();
    $base = $info['filename'] ?? '';
    $ext  = strtolower($info['extension'] ?? '');

    if ($base === '') {
        fwrite(STDERR, "[AVIS] Error: Missing target name.\n");
        return false;
    }

    if ($ext !== '' && !in_array($ext, ['avis', 'bin', 'php'], true)) {
        fwrite(STDERR, "[AVIS] Error: Unsupported extension '.$ext'. Use .avis, .bin, .php, or bare name.\n");
        return false;
    }

    // Redirected mirror path inside V1.3\template\win\bin\app\
    $mirrorBin = avis_bin_mirror_path($norm);

    $binCandidates = array_unique([
        $mirrorBin,
        AVIS_BIN_APP_DIR . "\\$base.bin",
        AVIS_BIN_APP_DIR . "\\$base\\$base.bin",
        "$dir\\$base.bin",
    ]);

    $srcCandidates = [
        "$dir\\$base.avis",
        "$dir\\$base.php",
        AVIS_WIN_ROOT_DIR . "\\apps\\$base\\$base.avis",
        AVIS_WIN_ROOT_DIR . "\\apps\\$base\\$base.php",
        AVIS_WIN_ROOT_DIR . "\\$base.avis",
        AVIS_WIN_ROOT_DIR . "\\$base.php",
    ];

    $foundBin = null;
    foreach ($binCandidates as $cand) {
        if ($cand !== '' && is_file($cand)) {
            $foundBin = realpath($cand) ?: $cand;
            break;
        }
    }

    $srcFile = null;
    foreach ($srcCandidates as $cand) {
        if (is_file($cand)) {
            $srcFile = realpath($cand) ?: $cand;
            break;
        }
    }

    // 1. Load prebuilt .bin from bin\app mirror if allowed and up-to-date
    if (!$noBin && !$forceCompile && $foundBin !== null) {
        $isFresh = ($srcFile === null) || (filemtime($foundBin) >= filemtime($srcFile));
        if ($isFresh && function_exists('avis_load_bin')) {
            return avis_load_bin($foundBin);
        }
    }

    // 2. If -c is passed and a compiler callback is provided, compile directly into $mirrorBin and load it
    if ($forceCompile && !$noBin && $srcFile !== null && $compileCallback !== null) {
        $compileCallback($srcFile, $mirrorBin);
        if (is_file($mirrorBin) && function_exists('avis_load_bin')) {
            return avis_load_bin($mirrorBin);
        }
    }

    // 3. Fallback to executing .avis or .php source
    if ($srcFile !== null) {
        return require $srcFile;
    }

    // 4. Last resort: load .bin if no source exists and -n wasn't requested
    if (!$noBin && $foundBin !== null && function_exists('avis_load_bin')) {
        return avis_load_bin($foundBin);
    }

    fwrite(STDERR, "[AVIS] Target not found in bin\\app mirror or source paths: $base\n");
    return false;
}

// CLI Dispatcher: supports `wher bin <name_avis_or_bin_or_php_only> -c -n`
if (PHP_SAPI === 'cli' || isset($argv)) {
    $args = $argv ?? [];
    array_shift($args);

    if (isset($args[0]) && in_array(strtolower($args[0]), ['wher', 'where'], true)) {
        array_shift($args);
        if (isset($args[0]) && strtolower($args[0]) === 'bin') {
            array_shift($args);
        }
    }

    $target       = '';
    $forceCompile = false;
    $noBin        = false;

    foreach ($args as $arg) {
        $low = strtolower($arg);
        if ($low === '-c') {
            $forceCompile = true;
        } elseif ($low === '-n') {
            $noBin = true;
        } elseif ($target === '' && ($arg[0] ?? '') !== '-') {
            $target = $arg;
        }
    }

    if ($target !== '') {
        avis_where_bin($target, $forceCompile, $noBin);
    }
}
