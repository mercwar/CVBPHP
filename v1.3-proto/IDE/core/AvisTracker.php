<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\core\AvisTracker.php

const FG_NS_WINS = 0;
const FG_NS_GDI  = 1;
const FG_NS_KERN = 2;
const FG_NS_MODS = 3;
const FG_NS_REG  = 4;
const FG_NS_IDS  = 5;

function avis_tracker_init(object $DLL, string $sessionName = 'default'): object
{
    // Call pre-defined avis_tracker.dll exports directly through $DLL
    $initOk     = ($DLL->call)('InitTrackerEngine');
    $rootLinked = ($DLL->call)('AvisTrack_IsRootLinked');

    $sessionFile = $DLL->dataDir . '\tracker_sessions.json';
    $history     = [];
    if (is_file($sessionFile)) {
        $decoded = json_decode((string)file_get_contents($sessionFile), true);
        if (is_array($decoded)) $history = $decoded;
    }

    $tracker = new stdClass();
    $tracker->initOk      = $initOk;
    $tracker->rootLinked  = $rootLinked;
    $tracker->sessionId   = $sessionName . '_' . date('Ymd_His') . '_' . getmypid();
    $tracker->sessionName = $sessionName;
    $tracker->sessionFile = $sessionFile;
    $tracker->startedAt   = date('c');
    $tracker->pid         = getmypid();
    $tracker->nextSlotId  = 1000;
    $tracker->entries     = [];
    $tracker->past        = $history;

    $DLL->tracker = $tracker;

    // 1. Track all directory roots inside FG_NS_KERN (MW_KERN)
    avis_tracker_store_string($DLL, FG_NS_KERN, 1, 'ROOT_IDE',   $DLL->ideDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 2, 'ROOT_CORE',  $DLL->coreDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 3, 'ROOT_DATA',  $DLL->dataDir);
    avis_tracker_store_string($DLL, FG_NS_KERN, 4, 'ROOT_EXT',   $DLL->extDir);
    avis_tracker_store_string($DLL, FG_NS_IDS,  1, 'AVIS_ENTRY', $DLL->avisFile);

    // 2. Track every loaded DLL handle inside FG_NS_MODS (MW_MODS)
    $modSlot = 10;
    foreach ($DLL->handles as $alias => $hMod) {
        avis_tracker_store_int64($DLL, FG_NS_MODS, $modSlot++, 'DLL_' . $alias, $hMod, $DLL->extDir . '\\' . $alias . '.dll');
    }

    return $tracker;
}

function avis_tracker_lookup_past(object $tracker, string $key): ?array
{
    for ($i = count($tracker->past) - 1; $i >= 0; $i--) {
        if (isset($tracker->past[$i]['entries'][$key])) {
            return $tracker->past[$i]['entries'][$key];
        }
    }
    return null;
}

function avis_tracker_store_int64(object $DLL, int $ns, int $slotId, string $key, int $value, string $tag = ''): array
{
    ($DLL->call)('_FG_LetEx', "{$ns}, {$slotId}, 8");
    $rawPtr = ($DLL->call)('_FG_GetEx', "{$ns}, {$slotId}");

    if ($rawPtr !== 0) {
        $lo = $value & 0xFFFFFFFF;
        $hi = ($value >> 32) & 0xFFFFFFFF;
        ($DLL->call)('RtlFillMemory', "{$rawPtr}, 8, 0");
        ($DLL->exec)("*(uint32_t*)({$rawPtr}) = {$lo}");
        ($DLL->exec)("*(uint32_t*)(" . ($rawPtr + 4) . ") = {$hi}");
    }

    $past    = avis_tracker_lookup_past($DLL->tracker, $key);
    $prevPtr = $past['nativePtrHex'] ?? null;
    $prevVal = $past['valueHex'] ?? null;

    $entry = [
        'key'          => $key,
        'ns'           => $ns,
        'slotId'       => $slotId,
        'size'         => 8,
        'tag'          => $tag,
        'value'        => $value,
        'valueHex'     => sprintf('0x%016X', $value),
        'prevValueHex' => $prevVal,
        'nativePtr'    => $rawPtr,
        'nativePtrHex' => sprintf('0x%016X', $rawPtr),
        'prevPtrHex'   => $prevPtr,
        'time'         => date('c'),
    ];

    $DLL->tracker->entries[$key] = $entry;
    return $entry;
}

function avis_tracker_store_string(object $DLL, int $ns, int $slotId, string $key, string $str): array
{
    $bytes = strlen($str) + 1;
    ($DLL->call)('_FG_LetEx', "{$ns}, {$slotId}, {$bytes}");
    $rawPtr = ($DLL->call)('_FG_GetEx', "{$ns}, {$slotId}");

    if ($rawPtr !== 0) {
        ($DLL->call)('lstrcpynA', "{$rawPtr}, \"" . addslashes($str) . "\", {$bytes}");
    }

    $past    = avis_tracker_lookup_past($DLL->tracker, $key);
    $prevPtr = $past['nativePtrHex'] ?? null;

    $entry = [
        'key'          => $key,
        'ns'           => $ns,
        'slotId'       => $slotId,
        'size'         => $bytes,
        'tag'          => $str,
        'nativePtr'    => $rawPtr,
        'nativePtrHex' => sprintf('0x%016X', $rawPtr),
        'prevPtrHex'   => $prevPtr,
        'time'         => date('c'),
    ];

    $DLL->tracker->entries[$key] = $entry;
    return $entry;
}

function avis_tracker_track_file(object $DLL, string $filePath): array
{
    $norm   = str_replace('/', '\\', $filePath);
    $key    = 'FILE_' . basename($norm);
    $slotId = $DLL->tracker->nextSlotId++;
    return avis_tracker_store_string($DLL, FG_NS_IDS, $slotId, $key, $norm);
}

function avis_tracker_save(object $DLL, int $maxSessions = 25): void
{
    $tracker    = $DLL->tracker;
    $sessions   = $tracker->past;
    $sessions[] = [
        'sessionId'   => $tracker->sessionId,
        'sessionName' => $tracker->sessionName,
        'rootLinked'  => $tracker->rootLinked,
        'startedAt'   => $tracker->startedAt,
        'savedAt'     => date('c'),
        'pid'         => $tracker->pid,
        'entries'     => $tracker->entries,
    ];

    if (count($sessions) > $maxSessions) {
        $sessions = array_slice($sessions, -$maxSessions);
    }

    $json = json_encode($sessions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json !== false) {
        $tmp = $tracker->sessionFile . '.tmp';
        file_put_contents($tmp, $json);
        rename($tmp, $tracker->sessionFile);
    }
}
