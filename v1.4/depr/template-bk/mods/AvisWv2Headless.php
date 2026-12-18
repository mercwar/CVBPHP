<?php
class AvisWv2Headless {
    private static bool $darkComInitialized = false;
    private static bool $headlessInitialized = false;
    private static int $darkComSlotId = 1110;
    private static int $headlessSlotId = 1120;
    // -------------------------------------------------------------------------
    // DarkCom Engine (DarkCom_InitEngine / ShutdownEngine / ExecuteFetch)
    // -------------------------------------------------------------------------
    public static function darkComInit(AvisFormContext $DLL): bool {
        if (self::$darkComInitialized) {
            return true;
        }
        $ok = (int)$DLL->exec('DarkCom_InitEngine()') !== 0;
        if ($ok) {
            self::$darkComInitialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$darkComSlotId, 64);
            }
        }
        return $ok;
    }
    public static function darkComShutdown(AvisFormContext $DLL): void {
        if (self::$darkComInitialized) {
            $DLL->exec('DarkCom_ShutdownEngine()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$darkComSlotId);
            }
            self::$darkComInitialized = false;
        }
    }
    public static function darkComFetch(
    AvisFormContext $DLL,
    string $url,
    string $method = 'GET',
    string $postData = '',
    int $outBufferSize = 262144
    ): string {
        if (!self::$darkComInitialized) {
            self::darkComInit($DLL);
        }
        $eUrl = addslashes($url);
        $eMethod = addslashes($method);
        $ePost = addslashes($postData);
        return (string)$DLL->exec(
        "DarkCom_ExecuteFetch(\"$eUrl\", \"$eMethod\", \"$ePost\", $outBufferSize)"
        );
    }
    // -------------------------------------------------------------------------
    // Headless WebView2 Engine (RunHeadlessInit / Request / Script / Shutdown)
    // -------------------------------------------------------------------------
    public static function headlessInit(AvisFormContext $DLL): bool {
        if (self::$headlessInitialized) {
            return true;
        }
        $ok = (int)$DLL->exec('RunHeadlessInit()') !== 0;
        if ($ok) {
            self::$headlessInitialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$headlessSlotId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY Headless Error', __FILE__, __LINE__, 'RunHeadlessInit() failed.');
        }
        return $ok;
    }
    public static function headlessRequest(
    AvisFormContext $DLL,
    string $url,
    string $method = 'GET',
    string $postData = '',
    int $outBufferSize = 262144
    ): string {
        if (!self::$headlessInitialized) {
            self::headlessInit($DLL);
        }
        $eUrl = addslashes($url);
        $eMethod = addslashes($method);
        $ePost = addslashes($postData);
        return (string)$DLL->exec(
        "RunHeadlessRequest(\"$eUrl\", \"$eMethod\", \"$ePost\", $outBufferSize)"
        );
    }
    public static function headlessScript(
    AvisFormContext $DLL,
    string $jsCode,
    int $outBufferSize = 262144
    ): string {
        if (!self::$headlessInitialized) {
            self::headlessInit($DLL);
        }
        $eJs = addslashes($jsCode);
        return (string)$DLL->exec("RunHeadlessScript(\"$eJs\", $outBufferSize)");
    }
    public static function headlessShutdown(AvisFormContext $DLL): void {
        if (self::$headlessInitialized) {
            $DLL->exec('RunHeadlessShutdown()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$headlessSlotId);
            }
            self::$headlessInitialized = false;
        }
    }
    // -------------------------------------------------------------------------
    // Unified Shutdown & Winsock2 (AvisWs2) Cooperation Helpers
    // -------------------------------------------------------------------------
    public static function shutdownAll(AvisFormContext $DLL): void {
        self::headlessShutdown($DLL);
        self::darkComShutdown($DLL);
        if (class_exists('AvisWv2')) {
            AvisWv2::shutdown($DLL);
        }
    }
    /**
    * Hands off a URL from WebView2/Headless directly to AvisWs2 async download
    * so binary streams bypass browser HTML wrapping and stay tracked in MW_KERN.
    */
    public static function offloadDownloadToWs2(
    AvisFormContext $DLL,
    string $url,
    string $destPath,
    string $sourceTag = 'headless'
    ): int {
        if (class_exists('AvisWs2')) {
            return AvisWs2::downloadAsync($DLL, $url, $destPath, AvisWs2::DEFAULT_USER_AGENT, $sourceTag);
        }
        return 0;
    }
}
