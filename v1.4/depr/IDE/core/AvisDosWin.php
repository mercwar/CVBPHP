<?php
// C:\Mercwar-AI\CVBPHP\v1.4\IDE\core\AvisDosWin.php

// ============================================================================
// PART 1: SESSION-DRIVEN DOS & BATCH ENGINE (avis_dos.dll)
// ============================================================================

function avis_dos_bind_session(object $DLL, int $hSession = 0): int
{
    if ($hSession === 0) {
        $hSession = ($DLL->call)('GetCurrentProcessId');
    }

    $DLL->dosSession = $hSession;
    $linked = ($DLL->call)('AvisDos_BindSession', (string)$hSession);
    $table  = ($DLL->call)('AvisDos_InitBatchTable', (string)$hSession);

    if (!empty($DLL->tracker)) {
        avis_tracker_store_int64($DLL, FG_NS_KERN, 20, 'DOS_SESSION_HANDLE', $hSession, "Bind={$linked}, Table={$table}");
    }

    return $linked;
}

function avis_dos_exec(object $DLL, string $dosCmd, int $maxChars = 16384): string
{
    $wCmd = avis_root_to_wide($DLL, $dosCmd, 930);
    $wOut = avis_root_alloc_scratch($DLL, 931, $maxChars * 2);
    if ($wCmd === 0 || $wOut === 0) return '';

    ($DLL->call)('AvisDos_ExecCmdW', "{$wCmd}, {$wOut}, {$maxChars}");
    $output = avis_root_from_wide($DLL, $wOut, $maxChars * 2, 932);

    if (!empty($DLL->tracker)) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_string($DLL, FG_NS_IDS, $slotId, 'DOS_CMD_' . $slotId, $dosCmd);
    }

    return $output;
}

function avis_dos_pipe_exec(object $DLL, string $scriptUtf8, string $workDir = '', int $maxChars = 32768): string
{
    $dir  = $workDir !== '' ? $workDir : $DLL->workDir;
    $wDir = avis_root_to_wide($DLL, $dir, 933);
    $wOut = avis_root_alloc_scratch($DLL, 934, $maxChars * 2);

    $len    = strlen($scriptUtf8) + 1;
    $srcBuf = FFI::new("char[{$len}]");
    FFI::memcpy($srcBuf, $scriptUtf8 . "\0", $len);
    $DLL->vars['dos_pipe_src'] = $srcBuf;
    $srcPtr = (int)$DLL->cbord->cast('intptr_t', FFI::addr($srcBuf[0]))->cdata;

    ($DLL->call)('AvisDos_PipeExecUtf8', "{$srcPtr}, {$wDir}, {$wOut}, {$maxChars}");
    $output = avis_root_from_wide($DLL, $wOut, $maxChars * 2, 935);

    if (!empty($DLL->tracker)) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_IDS, $slotId, 'DOS_PIPE_' . $slotId, $srcPtr, "Dir={$dir} (" . strlen($output) . " chars)");
    }

    return $output;
}

function avis_dos_save_batch(object $DLL, string $batchName, string $category, string $scriptBody): int
{
    $hSession = $DLL->dosSession ?? 0;
    $wName    = avis_root_to_wide($DLL, $batchName, 936);
    $wCat     = avis_root_to_wide($DLL, $category, 937);
    $wBody    = avis_root_to_wide($DLL, $scriptBody, 938);

    $ok = ($DLL->call)('AvisDos_SaveBatchW', "{$hSession}, {$wName}, {$wCat}, {$wBody}");

    if ($ok !== 0 && !empty($DLL->tracker)) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_string($DLL, FG_NS_IDS, $slotId, 'BATCH_DB_' . $batchName, "{$category}::{$batchName}");
    }

    return $ok;
}

function avis_dos_get_batch(object $DLL, string $batchName, int $maxBytes = 32768): string
{
    $hSession = $DLL->dosSession ?? 0;
    $wName    = avis_root_to_wide($DLL, $batchName, 939);
    $outPtr   = avis_root_alloc_scratch($DLL, 940, $maxBytes);
    if ($wName === 0 || $outPtr === 0) return '';

    $len = ($DLL->call)('AvisDos_GetBatchBodyUtf8W', "{$hSession}, {$wName}, {$outPtr}, {$maxBytes}");
    if ($len <= 0) return '';

    $phpBuf = FFI::new("char[{$len}]");
    $dstRaw = (int)$DLL->cbord->cast('intptr_t', FFI::addr($phpBuf[0]))->cdata;
    ($DLL->call)('RtlMoveMemory', "{$dstRaw}, {$outPtr}, {$len}");
    return rtrim(FFI::string($phpBuf, $len), "\0");
}

function avis_dos_run_db_batch(object $DLL, string $batchName, string $args = '', int $maxChars = 32768): string
{
    $hSession = $DLL->dosSession ?? 0;
    $wName    = avis_root_to_wide($DLL, $batchName, 941);
    $wArgs    = avis_root_to_wide($DLL, $args, 942);
    $wOut     = avis_root_alloc_scratch($DLL, 943, $maxChars * 2);

    ($DLL->call)('AvisDos_RunDbBatchW', "{$hSession}, {$wName}, {$wArgs}, {$wOut}, {$maxChars}");
    return avis_root_from_wide($DLL, $wOut, $maxChars * 2, 944);
}

function avis_dos_list_batches_json(object $DLL, int $maxBytes = 32768): string
{
    $hSession = $DLL->dosSession ?? 0;
    $outPtr   = avis_root_alloc_scratch($DLL, 945, $maxBytes);
    if ($outPtr === 0) return '[]';

    $len = ($DLL->call)('AvisDos_ListBatchesJsonUtf8', "{$hSession}, {$outPtr}, {$maxBytes}");
    if ($len <= 0) return '[]';

    $phpBuf = FFI::new("char[{$len}]");
    $dstRaw = (int)$DLL->cbord->cast('intptr_t', FFI::addr($phpBuf[0]))->cdata;
    ($DLL->call)('RtlMoveMemory', "{$dstRaw}, {$outPtr}, {$len}");
    return rtrim(FFI::string($phpBuf, $len), "\0");
}

function avis_dos_delete_batch(object $DLL, string $batchName): int
{
    $hSession = $DLL->dosSession ?? 0;
    $wName    = avis_root_to_wide($DLL, $batchName, 946);
    return ($DLL->call)('AvisDos_DeleteBatchW', "{$hSession}, {$wName}");
}

// ============================================================================
// PART 2: CONSOLE & MODULE DISPATCHER (avis_console.dll)
// ============================================================================

function avis_con_init(object $DLL): int
{
    ($DLL->call)('DC_InitHostInterface');
    $mainTid = ($DLL->call)('DC_GetMainThreadId');

    if (!empty($DLL->tracker)) {
        avis_tracker_store_int64($DLL, FG_NS_KERN, 23, 'CONSOLE_MAIN_TID', $mainTid, 'DC_GetMainThreadId()');
    }

    return $mainTid;
}

function avis_con_execute(object $DLL, string $mode, string $path, string $name, string $ext): int
{
    $res = ($DLL->call)(
        'DC_Execute',
        '"' . addslashes($mode) . '", "' . addslashes($path) . '", "' . addslashes($name) . '", "' . addslashes($ext) . '"'
    );

    if (!empty($DLL->tracker)) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_string($DLL, FG_NS_IDS, $slotId, 'CON_EXEC_' . $name, "{$mode}::{$path}\\{$name}.{$ext} => {$res}");
    }

    return $res;
}

function avis_con_dispatch_sync(object $DLL, string $mode, string $path, string $name, string $ext): int
{
    return ($DLL->call)(
        'DC_DispatchSync',
        '"' . addslashes($mode) . '", "' . addslashes($path) . '", "' . addslashes($name) . '", "' . addslashes($ext) . '"'
    );
}

function avis_con_execute_w(object $DLL, string $mode, string $path, string $name, string $ext): int
{
    $wMode = avis_root_to_wide($DLL, $mode, 947);
    $wPath = avis_root_to_wide($DLL, $path, 948);
    $wName = avis_root_to_wide($DLL, $name, 949);
    $wExt  = avis_root_to_wide($DLL, $ext,  950);

    return ($DLL->call)('AvisCon_ExecuteW', "{$wMode}, {$wPath}, {$wName}, {$wExt}");
}

function avis_con_find_slot(object $DLL, string $baseName): int
{
    $wBase = avis_root_to_wide($DLL, $baseName, 951);
    return ($DLL->call)('AvisCon_FindTrackedModuleSlotW', (string)$wBase);
}

function avis_con_get_slot_hwnd(object $DLL, int $slot): int
{
    return ($DLL->call)('AvisCon_GetSlotHwnd', (string)$slot);
}

function avis_con_process_msg(object $DLL, int $pMsg): int
{
    return ($DLL->call)('DC_ProcessHostMessage', (string)$pMsg);
}

function avis_con_unload_all(object $DLL): void
{
    ($DLL->call)('AvisCon_UnloadAllTrackedAssets');
}

// ============================================================================
// PART 3: WIN32 KERNEL & MEMORY WRAPPER
// ============================================================================

function avis_win_kernel_info(object $DLL): array
{
    $info = [
        'hInstance' => ($DLL->call)('GetModuleHandleA', '0'),
        'pid'       => ($DLL->call)('GetCurrentProcessId'),
        'tid'       => ($DLL->call)('GetCurrentThreadId'),
        'ticks'     => ($DLL->call)('GetTickCount64'),
        'lastError' => ($DLL->call)('GetLastError'),
    ];

    if (!empty($DLL->tracker)) {
        avis_tracker_store_int64($DLL, FG_NS_KERN, 21, 'WIN32_HINSTANCE', $info['hInstance'], 'GetModuleHandleA(0)');
        avis_tracker_store_int64($DLL, FG_NS_KERN, 22, 'WIN32_MAIN_TID',  $info['tid'],       'GetCurrentThreadId()');
    }

    return $info;
}

function avis_win_valloc(object $DLL, string $tag, int $bytes): int
{
    $ptr = ($DLL->call)('VirtualAlloc', "0, {$bytes}, 0x3000, 0x04");
    if ($ptr !== 0 && !empty($DLL->tracker)) {
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_KERN, $slotId, 'VALLOC_' . $tag, $ptr, "{$bytes} bytes (PAGE_READWRITE)");
    }
    return $ptr;
}

function avis_win_vfree(object $DLL, int $ptr): int
{
    if ($ptr === 0) return 0;
    return ($DLL->call)('VirtualFree', "{$ptr}, 0, 0x8000");
}
