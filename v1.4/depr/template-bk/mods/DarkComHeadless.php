<?php
class DarkComHeadless {
    private static bool $initialized = false;
    private static int $headlessSlotId = 1120;
    // -------------------------------------------------------------------------
    // Core DarkComHeadless Exports (4 Exports)
    // -------------------------------------------------------------------------
    public static function init(AvisFormContext $DLL): bool {
        if (self::$initialized) {
            return true;
        }
        $ok = (int)$DLL->exec('RunHeadlessInit()') !== 0;
        if ($ok) {
            self::$initialized = true;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_KERN, self::$headlessSlotId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY DarkComHeadless Error', __FILE__, __LINE__, 'RunHeadlessInit() failed.');
        }
        return $ok;
    }
    public static function request(
    AvisFormContext $DLL,
    string $url,
    string $method = 'GET',
    string $postData = '',
    int $outBufferSize = 262144
    ): string {
        if (!self::$initialized) {
            self::init($DLL);
        }
        $eUrl = addslashes($url);
        $eMethod = addslashes($method);
        $ePost = addslashes($postData);
        return (string)$DLL->exec(
        "RunHeadlessRequest(\"$eUrl\", \"$eMethod\", \"$ePost\", $outBufferSize)"
        );
    }
    public static function script(
    AvisFormContext $DLL,
    string $jsCode,
    int $outBufferSize = 262144
    ): string {
        if (!self::$initialized) {
            self::init($DLL);
        }
        $eJs = addslashes($jsCode);
        return (string)$DLL->exec("RunHeadlessScript(\"$eJs\", $outBufferSize)");
    }
    public static function shutdown(AvisFormContext $DLL): void {
        if (self::$initialized) {
            $DLL->exec('RunHeadlessShutdown()');
            if (class_exists('AvisTracker')) {
                AvisTracker::delEx($DLL, AvisTracker::NS_KERN, self::$headlessSlotId);
            }
            self::$initialized = false;
        }
    }
    // -------------------------------------------------------------------------
    // Convenience & AvisWs2 Cooperation Helpers
    // -------------------------------------------------------------------------
    public static function isInitialized(): bool {
        return self::$initialized;
    }
    /**
    * Requests a JSON endpoint via the headless browser session and decodes it directly.
    */
    public static function requestJson(
    AvisFormContext $DLL,
    string $url,
    string $method = 'GET',
    string $postData = '',
    int $outBufferSize = 262144
    ): array {
        $raw = self::request($DLL, $url, $method, $postData, $outBufferSize);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
    /**
    * Hands off a file/binary download URL to AvisWs2 async transfer so it runs tracked in MW_KERN.
    */
    public static function offloadDownloadToWs2(
    AvisFormContext $DLL,
    string $url,
    string $destPath
    ): int {
        if (class_exists('AvisWs2')) {
            return AvisWs2::downloadAsync($DLL, $url, $destPath, AvisWs2::DEFAULT_USER_AGENT, 'headless');
        }
        return 0;
    }
}
