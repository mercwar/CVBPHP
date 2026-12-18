<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — WebView2 Live HTML Preview MDI Child Manager
 * Location: programs\ide\CvbIdeWebViewChild.php
 */
final class CvbIdeWebViewChild
{
    public int $mdiWebView = 0;
    public int $hWv2View   = 0;

    private string $buildsDir;
    private int $lastWebCw = -1;
    private int $lastWebCh = -1;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir = $buildsDir;
    }

    public function open(int $hwndMdiClient): void
    {
        if ($this->mdiWebView !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0) {
            AvisWinCtrl::mdiActivate($hwndMdiClient, $this->mdiWebView);
            $this->resize(true);
            return;
        }

        $this->mdiWebView = AvisWinCtrl::createMdiChild($hwndMdiClient, 'WebView2 Live HTML Preview', 80, 60, 640, 460, true);
        if ($this->mdiWebView === 0) {
            return;
        }

        CvbIdeMdiChildren::enableClipChildren($this->mdiWebView);
        $rc = CvbIdeMdiChildren::getChildClientSize($this->mdiWebView);
        $w  = max(200, $rc['cw'] - 8);
        $h  = max(160, $rc['ch'] - 8);

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 4, $w, $h);
        if ($this->hWv2View !== 0) {
            AvisWv2::showHead($this->hWv2View, true);
            $html = '<!doctype html><html><head><meta charset="utf-8">'
                  . '<style>body{background:#121214;color:#e4e4e7;font-family:\'Segoe UI\',sans-serif;padding:24px}</style>'
                  . '</head><body>'
                  . '<h2>CVBPHP v1.4 — Live WebView2 Head</h2>'
                  . '<p>Powered by avis_wv2.dll + avis_wv2_head.dll + avis_wv2_headless.dll.</p>'
                  . '<button onclick="window.chrome?.webview?.postMessage(\'PING_FROM_WV2\')">Send WebMessage to PHP</button>'
                  . '</body></html>';
            AvisWv2::setHtml($this->hWv2View, $html, true);
        }
    }

    public function resize(bool $force = false): void
    {
        if (
            $this->mdiWebView === 0
            || $this->hWv2View === 0
            || (int) AvisWin32::IsWindow($this->mdiWebView) === 0
            || CvbIdeMdiChildren::isMinimized($this->mdiWebView)
        ) {
            return;
        }

        $rc = CvbIdeMdiChildren::getChildClientSize($this->mdiWebView);
        if ($rc['cw'] > 20 && $rc['ch'] > 20 && ($force || $rc['cw'] !== $this->lastWebCw || $rc['ch'] !== $this->lastWebCh)) {
            $this->lastWebCw = $rc['cw'];
            $this->lastWebCh = $rc['ch'];
            if (method_exists(AvisWv2::class, 'resizeHead')) {
                AvisWv2::resizeHead($this->hWv2View, 4, 4, $rc['cw'] - 8, $rc['ch'] - 8);
            }
        }
    }
}
