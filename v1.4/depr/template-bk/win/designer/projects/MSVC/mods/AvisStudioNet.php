<?php
class AvisStudioNet {
    public static function fetchAndBrowse(AvisFormContext $DLL): void {
        $url = trim($DLL->getText('txtUrl'));
        if ($url === '') {
            AvisStudioConnector::setStatus($DLL, 'Enter a URL in the Net URL bar first.');
            return;
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
            $DLL->setText('txtUrl', $url);
        }
        AvisStudioConnector::setStatus($DLL, "Connecting to {$url
    }
    ...");
    AvisStudioConnector::appendLog($DLL, "[NET] Requesting: {$url
}

");
// 1. Fetch via Winsock2 (AvisWs2)
AvisWs2::init($DLL);
$body = AvisWs2::fetchToWide($DLL, $url, AvisWs2::DEFAULT_USER_AGENT, 65536);
if ($body !== '') {
    AvisStudioConnector::appendLog($DLL, "[WS2 OK] Received " . strlen($body) . " bytes:\r\n" . substr($body, 0, 1200));
}

else {
    // 2. Fallback to DarkComHeadless
    $body = DarkComHeadless::request($DLL, $url, 'GET', '', 65536);
    if ($body !== '') {
        AvisStudioConnector::appendLog($DLL, "[HEADLESS OK] Received " . strlen($body) . " bytes:\r\n" . substr($body, 0, 1200));
    }
    else {
        AvisStudioConnector::appendLog($DLL, "[NET WARN] Winsock2/Headless returned empty body; trying WebView2 directly...");
    }
}

// 3. Initialize & attach embedded WebView2 over the editor pane
if (AvisWv2::isReady($DLL)) {
    $hSci = AvisRich::getActiveEditor();
    if ($hSci > 0) {
        $DLL->exec("ShowWindow($hSci, 0)");
    }
    AvisWv2::init($DLL);
    $attached = AvisWv2::attach($DLL);
    AvisWv2::resize($DLL, 288, 116, 1072, 462);
    if ($attached && AvisWv2::navigate($DLL, $url, 15000)) {
        $DLL->setText('btnToggleWeb', 'Scintilla');
        AvisStudioConnector::setStatus($DLL, "WebView2 Live: {$url
    }
    ");
    AvisStudioConnector::appendLog($DLL, "[WV2 OK] Navigated to {$url
}

");
}

elseif ($body !== '') {
    // Render fetched HTML/text inside WebView2 even if direct navigation timed out
    AvisWv2::navigateHtml($DLL, $body, 10000);
    $DLL->setText('btnToggleWeb', 'Scintilla');
    AvisStudioConnector::setStatus($DLL, "WebView2 Rendered Fetched Buffer: {$url
}

");
}

else {
    if ($hSci > 0) {
        $DLL->exec("ShowWindow($hSci, 5)");
    }
    AvisStudioConnector::setStatus($DLL, "WebView2 attach failed—check WebView2Loader.dll in ext\\");
    AvisStudioConnector::appendLog($DLL, "[WV2 ERROR] AvisWv2::attach() returned false.");
}

}

else {
    AvisStudioConnector::appendLog($DLL, "[WV2 ERROR] AvisWv2_IsReady() returned 0.");
}

}

public static function downloadAsyncWs2(AvisFormContext $DLL): void {
    $url = trim($DLL->getText('txtUrl'));
    if ($url === '') {
        return;
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    AvisWs2::init($DLL);
    $fileName = basename(parse_url($url, PHP_URL_PATH) ?: '') ?: 'download_' . time() . '.dat';
    $destPath = AvisFio::resolvePath($DLL, 'downloads\\' . $fileName);
    AvisRoot::ensureDir($DLL, dirname($destPath));
    $hThread = AvisWs2::downloadAsync($DLL, $url, $destPath, AvisWs2::DEFAULT_USER_AGENT, 'studio_ui');
    if ($hThread !== 0) {
        AvisStudioConnector::setStatus($DLL, "WS2 Async Download Started -> {$fileName
    }
    ");
    AvisStudioConnector::appendLog($DLL, "[WS2 ASYNC] Downloading {$url
}

-> {$destPath
}

(Thread: {$hThread
}

)");
AvisStudioWorkspace::refreshTree($DLL);
}

else {
    AvisStudioConnector::appendLog($DLL, "[WS2 ERROR] AvisWs2_DownloadAsyncW() failed for {$url
}

");
}

}

}
