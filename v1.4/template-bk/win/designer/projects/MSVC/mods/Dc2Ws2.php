<?php
class Dc2Ws2 {
    private static bool $initialized = false;
    private static int $engineSlotId = 1200;
    private static int $transferSlotCounter = 1210;
    private static array $activeTransfers = [];
    // -------------------------------------------------------------------------
    // Core dc2ws2 Exports (3 Exports)
    // -------------------------------------------------------------------------
    public static function init(AvisFormContext $DLL): bool {
        if (self::$initialized) {
            return true;
        }
        $ok = (int)$DLL->exec('Dc2ws2Init()') !== 0;
        if ($ok) {
            self::$initialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$engineSlotId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY DC2WS2 Error', __FILE__, __LINE__, 'Dc2ws2Init() failed.');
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
        if (self::$initialized) {
            $DLL->exec('Dc2ws2Cleanup()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$engineSlotId);
            }
            self::$initialized = false;
        }
    }
    public static function downloadAsync(
    AvisFormContext $DLL,
    string $url,
    string $destPath,
    mixed $networkConfigPtr = 0,
    string $ownerTag = 'dc2ws2'
    ): int {
        if (!self::$initialized) {
            self::init($DLL);
        }
        $resolvedDest = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $destPath) : $destPath;
        $eUrl = addslashes($url);
        $eDest = addslashes($resolvedDest);
        $hTransfer = (int)$DLL->exec("Dc2ws2DownloadAsync(\"$eUrl\", \"$eDest\", $networkConfigPtr)");
        if ($hTransfer !== 0) {
            $slotId = self::$transferSlotCounter++;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, $slotId, 64);
            }
            self::$activeTransfers[$hTransfer] = [
            'slotId' => $slotId,
            'hTransfer' => $hTransfer,
            'url' => $url,
            'destPath' => $resolvedDest,
            'owner' => $ownerTag,
            ];
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW(
            $DLL,
            'CYHY DC2WS2 Transfer Error',
            __FILE__,
            __LINE__,
            "Dc2ws2DownloadAsync failed for URL: {$url
        }
        "
        );
    }
    return $hTransfer;
}

// -------------------------------------------------------------------------
// Transfer State & Tracking Helpers
// -------------------------------------------------------------------------
public static function isInitialized(): bool {
    return self::$initialized;
}

public static function getActiveTransfers(): array {
    return self::$activeTransfers;
}

public static function untrackTransfer(AvisFormContext $DLL, int $hTransfer): void {
    if (isset(self::$activeTransfers[$hTransfer])) {
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$activeTransfers[$hTransfer]['slotId']);
        }
        unset(self::$activeTransfers[$hTransfer]);
    }
}

}
