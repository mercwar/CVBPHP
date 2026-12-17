<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\core\AvisRoot.php

function avis_root_alloc_scratch(object $DLL, int $slotId, int $bytes): int
{
    $buf = FFI::new("uint8_t[{$bytes}]");
    $DLL->vars["scratch_{$slotId}"] = $buf;
    return (int)$DLL->cbord->cast('intptr_t', FFI::addr($buf[0]))->cdata;
}

function avis_root_to_wide(object $DLL, string $utf8, int $slotId = 900): int
{
    $chars = unpack('C*', $utf8) ?: [];
    $chars[] = 0;
    $wideBytes = pack('v*', ...$chars);
    $len = strlen($wideBytes);

    $buf = FFI::new("char[{$len}]");
    FFI::memcpy($buf, $wideBytes, $len);
    $DLL->vars["wide_{$slotId}"] = $buf;

    return (int)$DLL->cbord->cast('intptr_t', FFI::addr($buf[0]))->cdata;
}

function avis_root_from_wide(object $DLL, int $widePtr, int $maxBytes = 1024, int $slotId = 901): string
{
    if ($widePtr === 0 || $widePtr === -1) return '';

    $phpBuf = FFI::new("char[{$maxBytes}]");
    $dstRaw = (int)$DLL->cbord->cast('intptr_t', FFI::addr($phpBuf[0]))->cdata;
    ($DLL->call)('RtlMoveMemory', "{$dstRaw}, {$widePtr}, {$maxBytes}");

    $raw   = FFI::string($phpBuf, $maxBytes);
    $units = unpack('v*', $raw) ?: [];
    $out   = '';
    foreach ($units as $u) {
        if ($u === 0) break;
        $out .= chr($u & 0xFF);
    }
    return $out;
}

function avis_root_get_root_dir(object $DLL): string
{
    $widePtr = avis_root_alloc_scratch($DLL, 902, 1024);
    if ($widePtr === 0 || $widePtr === -1) return '';

    ($DLL->call)('AvisRoot_GetRootDirW', "{$widePtr}, 512");
    return avis_root_from_wide($DLL, $widePtr, 1024, 903);
}

function avis_root_get_work_dir(object $DLL): string
{
    $widePtr = avis_root_alloc_scratch($DLL, 904, 1024);
    if ($widePtr === 0 || $widePtr === -1) return '';

    ($DLL->call)('AvisRoot_GetWorkDirW', "{$widePtr}, 512");
    return avis_root_from_wide($DLL, $widePtr, 1024, 905);
}

function avis_root_set_work_dir(object $DLL, string $dir): int
{
    $widePtr = avis_root_to_wide($DLL, $dir, 906);
    if ($widePtr === 0) return 0;

    return ($DLL->call)('AvisRoot_SetWorkDirW', (string)$widePtr);
}

function avis_root_ensure_dir(object $DLL, string $dir): int
{
    $widePtr = avis_root_to_wide($DLL, $dir, 907);
    if ($widePtr === 0) return 0;

    return ($DLL->call)('AvisRoot_EnsureDirW', (string)$widePtr);
}

function avis_root_dir_exists(object $DLL, string $dir): bool
{
    $widePtr = avis_root_to_wide($DLL, $dir, 908);
    if ($widePtr === 0) return false;

    return ($DLL->call)('AvisRoot_DirExistsW', (string)$widePtr) !== 0;
}

function avis_root_make_path(object $DLL, string $base, string $sub): string
{
    $wBase = avis_root_to_wide($DLL, $base, 909);
    $wSub  = avis_root_to_wide($DLL, $sub, 910);
    $wOut  = avis_root_alloc_scratch($DLL, 911, 1024);
    if ($wBase === 0 || $wSub === 0 || $wOut === 0) return $base . '\\' . $sub;

    ($DLL->call)('AvisRoot_MakePathW', "{$wBase}, {$wSub}, {$wOut}, 512");
    return avis_root_from_wide($DLL, $wOut, 1024, 912);
}

function avis_root_list_folder(object $DLL, string $dir, string $pattern = '*'): array
{
    $wDir = avis_root_to_wide($DLL, $dir, 913);
    $wPat = avis_root_to_wide($DLL, $pattern, 914);
    $wOut = avis_root_alloc_scratch($DLL, 915, 32768);
    if ($wDir === 0 || $wPat === 0 || $wOut === 0) return [];

    ($DLL->call)('AvisRoot_ListFolderW', "{$wDir}, {$wPat}, {$wOut}, 16384");
    $raw = avis_root_from_wide($DLL, $wOut, 32768, 916);
    if ($raw === '') return [];

    return array_values(array_filter(preg_split('/\r\n|\r|\n/', $raw)));
}

function avis_root_bind_session(object $DLL): array
{
    $nativeRoot = avis_root_get_root_dir($DLL);
    avis_root_set_work_dir($DLL, $DLL->ideDir);
    $activeWork = avis_root_get_work_dir($DLL);

    $dataDir = avis_root_make_path($DLL, $DLL->ideDir, 'data');
    $modsDir = avis_root_make_path($DLL, $DLL->ideDir, 'mods');
    avis_root_ensure_dir($DLL, $dataDir);
    avis_root_ensure_dir($DLL, $modsDir);

    $DLL->nativeRoot = $nativeRoot !== '' ? $nativeRoot : $DLL->ideDir;
    $DLL->workDir    = $activeWork !== '' ? $activeWork : $DLL->ideDir;

    avis_tracker_store_string($DLL, FG_NS_KERN, 1, 'NATIVE_AVIS_ROOT', $DLL->nativeRoot);
    avis_tracker_store_string($DLL, FG_NS_KERN, 2, 'SESSION_WORK_DIR', $DLL->workDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 3, 'SESSION_DATA_DIR', $dataDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 4, 'SESSION_MODS_DIR', $modsDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 5, 'ROOT_EXT',         $DLL->extDir);
    avis_tracker_store_string($DLL, FG_NS_IDS,  1, 'AVIS_ENTRY',       $DLL->avisFile);

    return [
        'nativeRoot' => $DLL->nativeRoot,
        'workDir'    => $DLL->workDir,
        'dataDir'    => $dataDir,
        'modsDir'    => $modsDir,
    ];
}
