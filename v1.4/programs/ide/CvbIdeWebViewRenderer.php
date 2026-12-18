<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — WebView2 HTML Renderer, URL Normalizer & Extra Window Launcher
 * Location: programs\ide\CvbIdeWebViewRenderer.php
 */
final class CvbIdeWebViewRenderer
{
    private CvbBrowserProfile $profile;

    /** @var array<int, array{hwndWin: int, hWv2: int}> */
    private array $extraWindows = array();

    public function __construct(CvbBrowserProfile $profile)
    {
        $this->profile = $profile;
    }

    public function loadUrl(int $mdiWebView, int $hWv2View, int $hwndComboUrl, string $url, bool $updateAddressBox): void
    {
        if ($hWv2View === 0) {
            return;
        }
        if ($updateAddressBox && $hwndComboUrl !== 0) {
            AvisWinCtrl::setText($hwndComboUrl, $url);
        }
        if (method_exists(AvisWv2::class, 'navigate')) {
            AvisWv2::navigate($hWv2View, $url);
        } elseif (method_exists(AvisWv2::class, 'evalJs')) {
            $escaped = addslashes($url);
            AvisWv2::evalJs($hWv2View, "window.location.href = '{$escaped}';");
        }
        AvisWinCtrl::setText($mdiWebView, 'WebView2 Browser — ' . $url);
    }

    public function renderWelcomePage(int $mdiWebView, int $hWv2View, int $hwndComboUrl): void
    {
        if ($hWv2View === 0) {
            return;
        }
        if ($hwndComboUrl !== 0) {
            AvisWinCtrl::setText($hwndComboUrl, $this->profile->getHomeUrl());
        }
        AvisWinCtrl::setText($mdiWebView, 'WebView2 Tabbed Browser — Start Page');

        $lt      = chr(60);
        $homeEsc = htmlspecialchars($this->profile->getHomeUrl(), ENT_QUOTES, 'UTF-8');
        $bmLinks = '';

        foreach ($this->profile->getBookmarks() as $bm) {
            $t = htmlspecialchars($bm['title'], ENT_QUOTES, 'UTF-8');
            $u = htmlspecialchars($bm['url'], ENT_QUOTES, 'UTF-8');
            $bmLinks .= $lt . 'a href="' . $u . '" style="display:inline-block;margin:4px 8px 4px 0;padding:8px 14px;background:#21262d;color:#58a6ff;border:1px solid #30363d;border-radius:6px;text-decoration:none;">'
                . $t . $lt . '/a>';
        }

        $html = $lt . '!doctype html>'
            . $lt . 'html>'
            . $lt . 'body style="background:#0d1117;color:#e6edf3;font-family:Segoe UI,sans-serif;padding:24px;">'
            . $lt . 'h2 style="color:#58a6ff;margin-top:0;">CVBPHP v1.4 — Multi-Tab WebView2 Browser' . $lt . '/h2>'
            . $lt . 'p>Home Page (Registry): ' . $lt . 'strong>' . $homeEsc . $lt . '/strong>' . $lt . '/p>'
            . $lt . 'h4 style="margin-bottom:8px;">Saved Bookmarks' . $lt . '/h4>'
            . $lt . 'div style="margin-bottom:16px;">' . $bmLinks . $lt . '/div>'
            . $lt . 'button onclick="window.chrome.webview.postMessage(\'ping_from_ide_browser\')" style="padding:8px 14px;background:#238636;color:#fff;border:none;border-radius:6px;cursor:pointer;">'
            . 'Send WebMessage to PHP'
            . $lt . '/button>'
            . $lt . '/body>'
            . $lt . '/html>';

        AvisWv2::setHtml($hWv2View, $html, true);
    }

    public function openNewBrowserWindow(string $url): void
    {
        $target = ($url === '' || $url === 'about:cvbphp-home')
            ? $this->profile->getHomeUrl()
            : $this->normalizeUrl($url);

        $offset = count($this->extraWindows) * 28;
        $hwnd   = AvisWinCtrl::createWindow('CVBPHP WebView2 — ' . $target, 180 + $offset, 120 + $offset, 920, 620);
        if ($hwnd === 0) {
            return;
        }

        AvisWinCtrl::show($hwnd, 5);
        $rc   = AvisRegState::getClientSize($hwnd);
        $w    = max(320, (int) ($rc['cw'] ?? 900));
        $h    = max(240, (int) ($rc['ch'] ?? 580));
        $hWv2 = AvisWv2::attachHead($hwnd, 0, 0, $w, $h);

        if ($hWv2 !== 0) {
            AvisWv2::showHead($hWv2, true);
            if (method_exists(AvisWv2::class, 'navigate')) {
                AvisWv2::navigate($hWv2, $target);
            } elseif (method_exists(AvisWv2::class, 'evalJs')) {
                $esc = addslashes($target);
                AvisWv2::evalJs($hWv2, "window.location.href = '{$esc}';");
            }
        }

        $this->extraWindows[] = array('hwndWin' => $hwnd, 'hWv2' => $hWv2);
    }

    public function normalizeUrl(string $raw): string
    {
        $url = trim($raw);
        if ($url === '' || $url === 'about:cvbphp-home') {
            return '';
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url;
        }
        return $url;
    }

    public function makeShortTitle(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $short = preg_replace('/^www\./i', '', $host) ?: $host;
            return mb_substr($short, 0, 16);
        }
        return mb_substr($url, 0, 16);
    }
}
