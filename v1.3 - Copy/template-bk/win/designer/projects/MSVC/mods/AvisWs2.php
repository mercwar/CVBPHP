<?php
class AvisWs2 {
    public const DEFAULT_USER_AGENT = 'CVBPHP-AVIS/1.3 (Win64; WebView2-Headless)';
    private static bool $ws2Initialized = false;
    private static bool $dc2Initialized = false;
    private static int $engineSlotId = 1000;
    private static int $transferSlotCounter = 1010;
    private static array $activeTransfers = [];
    // -------------------------------------------------------------------------
    // Readiness & Engine Lifecycle (AvisWs2_IsReady / Init / Cleanup + Dc2ws2*)
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisWs2_IsReady()') !== 0;
    }
    public static function init(AvisFormContext $DLL): bool {
        if (self::$ws2Initialized) {
            return true;
        }
        $ok = (int)$DLL->exec('AvisWs2_Init()') !== 0;
        if ($ok) {
            self::$ws2Initialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$engineSlotId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY Winsock2 Error', __FILE__, __LINE__, 'AvisWs2_Init() failed.');
        }
        return $ok;
    }
    public static function cleanup(AvisFormContext $DLL): void {
        foreach (self::$activeTransfers as $transfer) {
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, $transfer['slotId']);
            }
        }
        self::$activeTransfers = [];
        if (self::$dc2Initialized) {
            $DLL->exec('Dc2ws2Cleanup()');
            self::$dc2Initialized = false;
        }
        if (self::$ws2Initialized) {
            $DLL->exec('AvisWs2_Cleanup()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$engineSlotId);
            }
            self::$ws2Initialized = false;
        }
    }
    public static function dc2Init(AvisFormContext $DLL): bool {
        if (self::$dc2Initialized) {
            return true;
        }
        $ok = (int)$DLL->exec('Dc2ws2Init()') !== 0;
        if ($ok) {
            self::$dc2Initialized = true;
        }
        return $ok;
    }
    public static function dc2Cleanup(AvisFormContext $DLL): void {
        if (self::$dc2Initialized) {
            $DLL->exec('Dc2ws2Cleanup()');
            self::$dc2Initialized = false;
        }
    }
    // -------------------------------------------------------------------------
    // Synchronous & Asynchronous Downloads (Tracked in MW_KERN)
    // -------------------------------------------------------------------------
    public static function download(
    AvisFormContext $DLL,
    string $url,
    string $destPath,
    string $userAgent = self::DEFAULT_USER_AGENT
    ): bool {
        if (!self::$ws2Initialized) {
            self::init($DLL);
        }
        $resolvedDest = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $destPath) : $destPath;
        $eUrl = addslashes($url);
        $eDest = addslashes($resolvedDest);
        $eUa = addslashes($userAgent);
        $ok = (int)$DLL->exec("AvisWs2_DownloadW(\"$eUrl\", \"$eDest\", \"$eUa\")") !== 0;
        if (!$ok && class_exists('CYHYBox')) {
            CYHYBox::showReportW(
            $DLL,
            'CYHY Download Error',
            __FILE__,
            __LINE__,
            "AvisWs2_DownloadW failed for URL: {$url
        }
        "
        );
    }
    return $ok;
}

public static function downloadAsync(
AvisFormContext $DLL,
string $url,
string $destPath,
string $userAgent = self::DEFAULT_USER_AGENT,
string $ownerTag = 'webview2'
): int {
    if (!self::$ws2Initialized) {
        self::init($DLL);
    }
    $resolvedDest = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $destPath) : $destPath;
    $eUrl = addslashes($url);
    $eDest = addslashes($resolvedDest);
    $eUa = addslashes($userAgent);
    $hThread = (int)$DLL->exec("AvisWs2_DownloadAsyncW(\"$eUrl\", \"$eDest\", \"$eUa\")");
    if ($hThread !== 0) {
        self::trackTransfer($DLL, $hThread, $url, $resolvedDest, $ownerTag);
    }
    return $hThread;
}

public static function dc2DownloadAsync(
AvisFormContext $DLL,
string $url,
string $destPath,
mixed $networkConfigPtr = 0,
string $ownerTag = 'headless'
): int {
    if (!self::$dc2Initialized) {
        self::dc2Init($DLL);
    }
    $resolvedDest = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $destPath) : $destPath;
    $eUrl = addslashes($url);
    $eDest = addslashes($resolvedDest);
    $hThread = (int)$DLL->exec("Dc2ws2DownloadAsync(\"$eUrl\", \"$eDest\", $networkConfigPtr)");
    if ($hThread !== 0) {
        self::trackTransfer($DLL, $hThread, $url, $resolvedDest, $ownerTag);
    }
    return $hThread;
}

public static function waitTransfer(
AvisFormContext $DLL,
int $threadHandle,
int $timeoutMs = 5000
): int {
    $status = (int)$DLL->exec("AvisWs2_WaitTransfer($threadHandle, $timeoutMs)");
    if ($status !== 0) {
        self::untrackTransfer($DLL, $threadHandle);
    }
    return $status;
}

// -------------------------------------------------------------------------
// Direct Wide-Text & JSON Fetch (For WebView2 & Headless IPC / APIs)
// -------------------------------------------------------------------------
public static function fetchToWide(
AvisFormContext $DLL,
string $url,
string $userAgent = self::DEFAULT_USER_AGENT,
int $maxChars = 262144
): string {
    if (!self::$ws2Initialized) {
        self::init($DLL);
    }
    $eUrl = addslashes($url);
    $eUa = addslashes($userAgent);
    return (string)$DLL->exec("AvisWs2_FetchToWideW(\"$eUrl\", \"$eUa\", $maxChars)");
}

/**
* Fetches a URL directly into a native AVIS_JSON_HANDLE for zero-copy parsing
* or forwarding to WebView2 / Headless bridge controls.
*/
public static function fetchToJsonHandle(
AvisFormContext $DLL,
string $url,
string $userAgent = self::DEFAULT_USER_AGENT
): int {
    if (!self::$ws2Initialized) {
        self::init($DLL);
    }
    $eUrl = addslashes($url);
    $eUa = addslashes($userAgent);
    return (int)$DLL->exec("AvisWs2_FetchToJsonW(\"$eUrl\", \"$eUa\")");
}

/**
* Convenience helper for WebView2 / Headless message loops:
* Fetches a JSON endpoint, extracts a key via AvisJsonXml, frees the handle, and returns the string.
*/
public static function fetchJsonKey(
AvisFormContext $DLL,
string $url,
string $keyPath,
string $userAgent = self::DEFAULT_USER_AGENT
): string {
    $hJson = self::fetchToJsonHandle($DLL, $url, $userAgent);
    if ($hJson === 0) {
        return '';
    }
    $value = '';
    if (class_exists('AvisJsonXml')) {
        $value = AvisJsonXml::jsonGetString($DLL, $hJson, $keyPath);
        AvisJsonXml::jsonFree($DLL, $hJson);
    }
    else {
        $value = (string)$DLL->exec("AvisJson_GetStringW($hJson, \"" . addslashes($keyPath) . "\", 8192)");
        $DLL->exec("AvisJson_Free($hJson)");
    }
    return $value;
}

/**
* Non-blocking poll intended for Form_Tick() so WebView2 and Headless async downloads
* automatically clean up their tracker handles once finished.
*/
public static function pollActiveTransfers(AvisFormContext $DLL): array {
    $completed = [];
    foreach (self::$activeTransfers as $hThread => $info) {
        $status = (int)$DLL->exec("AvisWs2_WaitTransfer($hThread, 0)");
        if ($status !== 0) {
            $completed[] = $info;
            self::untrackTransfer($DLL, $hThread);
        }
    }
    return $completed;
}

public static function getActiveTransfers(): array {
    return self::$activeTransfers;
}

// -------------------------------------------------------------------------
// Internal Tracker Registration
// -------------------------------------------------------------------------
private static function trackTransfer(
AvisFormContext $DLL,
int $hThread,
string $url,
string $destPath,
string $ownerTag
): void {
    $slotId = self::$transferSlotCounter++;
    if (class_exists('AvisTracker')) {
        AvisTracker::letEx($DLL, AvisTracker::NS_KERN, $slotId, 64);
    }
    self::$activeTransfers[$hThread] = [
    'slotId' => $slotId,
    'hThread' => $hThread,
    'url' => $url,
    'destPath' => $destPath,
    'owner' => $ownerTag,
    ];
}

private static function untrackTransfer(AvisFormContext $DLL, int $hThread): void {
    if (isset(self::$activeTransfers[$hThread])) {
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$activeTransfers[$hThread]['slotId']);
        }
        unset(self::$activeTransfers[$hThread]);
    }
}

}
