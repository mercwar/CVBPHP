<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\core\AvisFio.php

function avis_fio_exists(object $DLL, string $filePath): bool
{
    $wPath = avis_root_to_wide($DLL, $filePath, 920);
    if ($wPath === 0) return false;

    return ($DLL->call)('AvisFio_FileExistsW', (string)$wPath) !== 0;
}

function avis_fio_delete(object $DLL, string $filePath): bool
{
    $wPath = avis_root_to_wide($DLL, $filePath, 921);
    if ($wPath === 0) return false;

    return ($DLL->call)('AvisFio_DeleteFileW', (string)$wPath) !== 0;
}

function avis_fio_read_utf8(object $DLL, string $filePath): string
{
    $wPath = avis_root_to_wide($DLL, $filePath, 922);
    if ($wPath === 0) return '';

    $outBytesPtr = avis_root_alloc_scratch($DLL, 923, 8);
    if ($outBytesPtr === 0) return '';

    $bufPtr = ($DLL->call)('AvisFio_ReadAllUtf8W', "{$wPath}, {$outBytesPtr}");
    if ($bufPtr === 0) return '';

    $byteLen = (int)($DLL->exec)("*(uint32_t*)({$outBytesPtr})");
    $content = '';

    if ($byteLen > 0) {
        $phpBuf = FFI::new("char[{$byteLen}]");
        $dstRaw = (int)$DLL->cbord->cast('intptr_t', FFI::addr($phpBuf[0]))->cdata;
        ($DLL->call)('RtlMoveMemory', "{$dstRaw}, {$bufPtr}, {$byteLen}");
        $content = FFI::string($phpBuf, $byteLen);
    }

    if (!empty($DLL->tracker)) {
        $norm   = str_replace('/', '\\', $filePath);
        $key    = 'FIO_READ_' . basename($norm);
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_IDS, $slotId, $key, $bufPtr, "{$norm} ({$byteLen} bytes)");
    }

    ($DLL->call)('AvisFio_FreeBuffer', (string)$bufPtr);
    return $content;
}

function avis_fio_write_utf8(object $DLL, string $filePath, string $utf8Data): bool
{
    $wPath = avis_root_to_wide($DLL, $filePath, 924);
    if ($wPath === 0) return false;

    $byteLen = strlen($utf8Data);
    $allocSz = $byteLen > 0 ? $byteLen : 1;
    $phpBuf  = FFI::new("char[{$allocSz}]");
    if ($byteLen > 0) {
        FFI::memcpy($phpBuf, $utf8Data, $byteLen);
    }
    $srcPtr = (int)$DLL->cbord->cast('intptr_t', FFI::addr($phpBuf[0]))->cdata;

    $ok = ($DLL->call)('AvisFio_WriteAllUtf8W', "{$wPath}, {$srcPtr}, {$byteLen}") !== 0;

    if ($ok && !empty($DLL->tracker)) {
        $norm   = str_replace('/', '\\', $filePath);
        $key    = 'FIO_WRITE_' . basename($norm);
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_IDS, $slotId, $key, $srcPtr, "{$norm} ({$byteLen} bytes)");
    }

    return $ok;
}

function avis_fio_open_read(object $DLL, string $filePath): int
{
    $wPath = avis_root_to_wide($DLL, $filePath, 926);
    if ($wPath === 0) return 0;

    $hFile = ($DLL->call)('AvisFio_OpenReadW', (string)$wPath);
    if ($hFile !== 0 && !empty($DLL->tracker)) {
        $norm   = str_replace('/', '\\', $filePath);
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_IDS, $slotId, 'FIO_HNDL_' . basename($norm), $hFile, $norm);
    }
    return $hFile;
}

function avis_fio_open_write(object $DLL, string $filePath, int $appendMode = 0): int
{
    $wPath = avis_root_to_wide($DLL, $filePath, 927);
    if ($wPath === 0) return 0;

    $hFile = ($DLL->call)('AvisFio_OpenWriteW', "{$wPath}, {$appendMode}");
    if ($hFile !== 0 && !empty($DLL->tracker)) {
        $norm   = str_replace('/', '\\', $filePath);
        $slotId = $DLL->tracker->nextSlotId++;
        avis_tracker_store_int64($DLL, FG_NS_IDS, $slotId, 'FIO_HNDL_' . basename($norm), $hFile, $norm);
    }
    return $hFile;
}

function avis_fio_get_size(object $DLL, int $hFile): int
{
    if ($hFile === 0) return 0;
    return ($DLL->call)('AvisFio_GetSize', (string)$hFile);
}

function avis_fio_close(object $DLL, int $hFile): int
{
    if ($hFile === 0) return 0;
    return ($DLL->call)('AvisFio_Close', (string)$hFile);
}
