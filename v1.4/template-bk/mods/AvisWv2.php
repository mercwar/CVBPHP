<?php
class AvisWv2 {
    private static bool $wv2Initialized = false;
    private static int $hostHwnd = 0;
    private static int $wv2WinSlotId = 1100;
    // -------------------------------------------------------------------------
    // Readiness & Hosted WebView2 Lifecycle
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisWv2_IsReady()') !== 0;
    }
    public static function init(AvisFormContext $DLL, ?string $userDataDir = null): bool {
        if (self::$wv2Initialized) {
            return true;
        }
        $resolvedDir = self::resolveUserDataDir($DLL, $userDataDir);
        $eDir = addslashes($resolvedDir);
        $ok = (int)$DLL->exec("AvisWv2_InitW(\"$eDir\")") !== 0;
        if ($ok) {
            self::$wv2Initialized = true;
            self::$hostHwnd = self::getHostHwnd($DLL);
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_WINS, self::$wv2WinSlotId, 64);
            }
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW($DLL, 'CYHY WebView2 Error', __FILE__, __LINE__, "AvisWv2_InitW failed at: {$resolvedDir
        }
        ");
    }
    return $ok;
}

public static function attach(
AvisFormContext $DLL,
?string $userDataDir = null,
?int $parentHwnd = null
): bool {
    $parent = $parentHwnd ?? (int)$DLL->win->hwnd;
    $resolvedDir = self::resolveUserDataDir($DLL, $userDataDir);
    $eDir = addslashes($resolvedDir);
    $ok = (int)$DLL->exec("AvisWv2_AttachW($parent, \"$eDir\")") !== 0;
    if ($ok) {
        self::$wv2Initialized = true;
        self::$hostHwnd = self::getHostHwnd($DLL);
        if (class_exists('AvisTracker')) {
            AvisTracker::letEx($DLL, AvisTracker::NS_WINS, self::$wv2WinSlotId, 64);
        }
    }
    elseif (class_exists('CYHYBox')) {
        CYHYBox::showReportW($DLL, 'CYHY WebView2 Attach Error', __FILE__, __LINE__, 'AvisWv2_AttachW failed.');
    }
    return $ok;
}

public static function resize(AvisFormContext $DLL, int $x, int $y, int $width, int $height): bool {
    return (int)$DLL->exec("AvisWv2_Resize($x, $y, $width, $height)") !== 0;
}

public static function shutdown(AvisFormContext $DLL): void {
    if (self::$wv2Initialized) {
        $DLL->exec('AvisWv2_Shutdown()');
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, AvisTracker::NS_WINS, self::$wv2WinSlotId);
        }
        self::$wv2Initialized = false;
        self::$hostHwnd = 0;
    }
}

public static function getHostHwnd(AvisFormContext $DLL): int {
    $hwnd = (int)$DLL->exec('AvisWv2_GetHostHwnd()');
    if ($hwnd !== 0) {
        self::$hostHwnd = $hwnd;
    }
    return $hwnd;
}

// -------------------------------------------------------------------------
// Navigation, JavaScript Execution & WebMessage IPC
// -------------------------------------------------------------------------
public static function navigate(AvisFormContext $DLL, string $url, int $timeoutMs = 15000): bool {
    $eUrl = addslashes($url);
    return (int)$DLL->exec("AvisWv2_NavigateW(\"$eUrl\", $timeoutMs)") !== 0;
}

public static function navigateHtml(AvisFormContext $DLL, string $html, int $timeoutMs = 10000): bool {
    $eHtml = addslashes($html);
    return (int)$DLL->exec("AvisWv2_NavigateHtmlW(\"$eHtml\", $timeoutMs)") !== 0;
}

public static function execScript(
AvisFormContext $DLL,
string $jsCode,
int $maxChars = 262144,
int $timeoutMs = 10000
): string {
    $eJs = addslashes($jsCode);
    return (string)$DLL->exec("AvisWv2_ExecScriptW(\"$eJs\", $maxChars, $timeoutMs)");
}

public static function waitWebMessage(
AvisFormContext $DLL,
int $maxChars = 262144,
int $timeoutMs = 50
): string {
    return (string)$DLL->exec("AvisWv2_WaitWebMessageW($maxChars, $timeoutMs)");
}

/**
* Evaluates JS inside WebView2 and returns a native AVIS_JSON_HANDLE for AvisJsonXml.
*/
public static function evalToJsonHandle(
AvisFormContext $DLL,
string $jsCode,
int $timeoutMs = 10000
): int {
    $eJs = addslashes($jsCode);
    return (int)$DLL->exec("AvisWv2_EvalToJsonW(\"$eJs\", $timeoutMs)");
}

public static function pushResponseToHwnd(AvisFormContext $DLL, int $targetHwnd): bool {
    return (int)$DLL->exec("AvisWv2_PushResponseToHwnd($targetHwnd)") !== 0;
}

// -------------------------------------------------------------------------
// WebView2 Network Fetch & Capture Buffer
// -------------------------------------------------------------------------
public static function fetch(
AvisFormContext $DLL,
string $url,
string $method = 'GET',
string $postData = '',
int $maxChars = 262144
): string {
    $eUrl = addslashes($url);
    $eMethod = addslashes($method);
    $ePost = addslashes($postData);
    return (string)$DLL->exec(
    "AvisWv2_FetchW(\"$eUrl\", \"$eMethod\", \"$ePost\", $maxChars)"
    );
}

public static function getLastResponse(AvisFormContext $DLL, int $maxChars = 262144): string {
    return (string)$DLL->exec("AvisWv2_GetLastResponseW($maxChars)");
}

public static function saveCapture(AvisFormContext $DLL, string $outFilePath): bool {
    $resolvedPath = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $outFilePath) : $outFilePath;
    $ePath = addslashes($resolvedPath);
    return (int)$DLL->exec("AvisWv2_SaveCaptureW(\"$ePath\")") !== 0;
}

public static function resolveUserDataDir(AvisFormContext $DLL, ?string $customDir): string {
    if ($customDir !== null && $customDir !== '') {
        return $customDir;
    }
    $base = '';
    if (class_exists('AvisTracker')) {
        $root = AvisTracker::getTrackedRoot(1);
        $base = $root['workDir'] ?? $root['rootDir'] ?? '';
    }
    if ($base === '' && class_exists('AvisRoot')) {
        $base = AvisRoot::getWorkDir($DLL);
    }
    $profileDir = class_exists('AvisRoot')
    ? AvisRoot::makePath($DLL, $base, 'wv2_profile')
    : $base . '\wv2_profile';
    if (class_exists('AvisRoot')) {
        AvisRoot::ensureDir($DLL, $profileDir);
    }
    return $profileDir;
}

}
