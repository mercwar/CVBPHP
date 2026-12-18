<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — MDI Child Windows (Form Designer, Rich Code Editor, Console & WebView2)
 * Location: programs\ide\CvbIdeMdiChildren.php
 */
final class CvbIdeMdiChildren
{
    public const RICH_CODE    = 310;
    public const RICH_LOG     = 320;
    public const RICH_PROMPT  = 321;
    public const BTN_SEND_DOS = 322;

    public int $mdiFormDesign   = 0;
    public int $mdiCodeEditor   = 0;
    public int $mdiConsole      = 0;
    public int $mdiWebView      = 0;

    public int $hwndRichCode    = 0;
    public int $hwndRichLog     = 0;
    public int $hwndRichPrompt  = 0;
    public int $hwndBtnSendDos  = 0;
    public int $hwndBtnWs2Get   = 0;
    public int $hwndBtnClearLog = 0;
    public int $hWv2View        = 0;

    private string $buildsDir;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir = $buildsDir;
    }

    public function spawnAll(int $hwndMdiClient, string $initialCode): void
    {
        $clip = 0x04000000; // WS_CLIPSIBLINGS

        // 1. Form1 Designer MDI Child
        $this->mdiFormDesign = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Design]', 10, 10, 430, 390, true);
        self::enableClipChildren($this->mdiFormDesign);
        AvisTracker::bind('MDI_FORM_DESIGN', $this->mdiFormDesign);

        // 2. Scintilla / RichEdit Code Editor MDI Child
        $this->mdiCodeEditor = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Code]', 450, 10, 420, 390, true);
        self::enableClipChildren($this->mdiCodeEditor);
        $this->hwndRichCode  = AvisRich::create($this->mdiCodeEditor, self::RICH_CODE, 6, 6, 396, 340, false, 'php');
        AvisRich::setText($this->hwndRichCode, $initialCode);
        AvisTracker::bind('MDI_CODE_EDITOR', $this->mdiCodeEditor);

        // 3. DOS & Outbound Winsock2 Console MDI Child
        $this->mdiConsole = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Console [DOS + Outbound WS2]', 10, 410, 860, 365, true);
        self::enableClipChildren($this->mdiConsole);
        $this->hwndRichLog = AvisWinCtrl::createControl(
            $this->mdiConsole,
            'EDIT',
            self::RICH_LOG,
            '',
            8,
            8,
            830,
            165,
            0x00200844 | 0x00100000 | $clip
        );
        $this->hwndRichPrompt = AvisWinCtrl::createControl(
            $this->mdiConsole,
            'EDIT',
            self::RICH_PROMPT,
            '',
            8,
            179,
            830,
            78,
            0x00200044 | 0x00100000 | $clip
        );

        $this->hwndBtnSendDos  = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::BTN_SEND_DOS, 'Send DOS / Batch', 8, 263, 175, 28, $clip);
        $this->hwndBtnWs2Get   = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_WS2_GET, 'WS2 HTTP GET Test', 191, 263, 165, 28, $clip);
        $this->hwndBtnClearLog = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_CLEAR_LOG, 'Clear Console', 364, 263, 130, 28, $clip);
        AvisTracker::bind('MDI_CONSOLE', $this->mdiConsole);

        $this->resize();
    }

    public function resize(): void
    {
        // 1. Code Editor child -> stretch AvisRich when not minimized
        if ($this->mdiCodeEditor !== 0 && $this->hwndRichCode !== 0 && !self::isMinimized($this->mdiCodeEditor)) {
            $rc = self::getChildClientSize($this->mdiCodeEditor);
            if ($rc['cw'] > 20 && $rc['ch'] > 20) {
                AvisWin32::MoveWindow($this->hwndRichCode, 4, 4, $rc['cw'] - 8, $rc['ch'] - 8, true);
                AvisWin32::InvalidateRect($this->hwndRichCode, 0, true);
            }
        }

        // 2. Console MDI child -> stretch log, prompt, and adapt button rows when not minimized
        if ($this->mdiConsole !== 0 && !self::isMinimized($this->mdiConsole)) {
            $rc = self::getChildClientSize($this->mdiConsole);
            $cw = $rc['cw'];
            $ch = $rc['ch'];

            if ($cw > 40 && $ch > 100) {
                $pad      = 8;
                $btnH     = 26;
                $twoRows  = ($cw < 510);
                $btnAreaH = $twoRows ? ($btnH * 2 + 6) : $btnH;
                $btnTopY  = $ch - $btnAreaH - $pad;

                $availH   = max(90, $btnTopY - ($pad * 3));
                $promptH  = max(48, (int) round($availH * 0.28));
                $logH     = max(50, $availH - $promptH);
                $promptY  = $pad + $logH + $pad;
                $innerW   = max(100, $cw - ($pad * 2));

                if ($this->hwndRichLog !== 0) {
                    AvisWin32::MoveWindow($this->hwndRichLog, $pad, $pad, $innerW, $logH, true);
                    AvisWin32::InvalidateRect($this->hwndRichLog, 0, true);
                }
                if ($this->hwndRichPrompt !== 0) {
                    AvisWin32::MoveWindow($this->hwndRichPrompt, $pad, $promptY, $innerW, $promptH, true);
                    AvisWin32::InvalidateRect($this->hwndRichPrompt, 0, true);
                }

                if ($twoRows) {
                    $halfW = max(80, (int) floor(($innerW - 6) / 2));
                    if ($this->hwndBtnSendDos !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnSendDos, $pad, $btnTopY, $halfW, $btnH, true);
                    }
                    if ($this->hwndBtnWs2Get !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnWs2Get, $pad + $halfW + 6, $btnTopY, $halfW, $btnH, true);
                    }
                    if ($this->hwndBtnClearLog !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnClearLog, $pad, $btnTopY + $btnH + 6, $innerW, $btnH, true);
                    }
                } else {
                    if ($this->hwndBtnSendDos !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnSendDos, 8, $btnTopY, 175, $btnH, true);
                    }
                    if ($this->hwndBtnWs2Get !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnWs2Get, 191, $btnTopY, 165, $btnH, true);
                    }
                    if ($this->hwndBtnClearLog !== 0) {
                        AvisWin32::MoveWindow($this->hwndBtnClearLog, 364, $btnTopY, 130, $btnH, true);
                    }
                }

                foreach (array($this->hwndBtnSendDos, $this->hwndBtnWs2Get, $this->hwndBtnClearLog) as $btn) {
                    if ($btn !== 0) {
                        AvisWin32::InvalidateRect($btn, 0, true);
                    }
                }
            }
        }

        // 3. WebView2 Live Preview child -> stretch WebView2 host bounds when not minimized
        if ($this->mdiWebView !== 0 && $this->hWv2View !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0 && !self::isMinimized($this->mdiWebView)) {
            $rc = self::getChildClientSize($this->mdiWebView);
            if ($rc['cw'] > 20 && $rc['ch'] > 20 && method_exists(AvisWv2::class, 'resizeHead')) {
                AvisWv2::resizeHead($this->hWv2View, 4, 4, $rc['cw'] - 8, $rc['ch'] - 8);
            }
        }
    }

    private static function enableClipChildren(int $hwnd): void
    {
        if ($hwnd === 0) {
            return;
        }
        $st = (int) AvisWin32::GetWindowLongPtrA($hwnd, -16);
        AvisWin32::SetWindowLongPtrA($hwnd, -16, $st | 0x02000000 | 0x04000000);
    }

    private static function isMinimized(int $hwnd): bool
    {
        if ($hwnd === 0) {
            return false;
        }
        $st = (int) AvisWin32::GetWindowLongPtrA($hwnd, -16);
        return (($st & 0x20000000) !== 0);
    }

    private static function getChildClientSize(int $hwnd): array
    {
        $buf = pack('llll', 0, 0, 0, 0);
        AvisWin32::GetClientRect($hwnd, $buf);
        $r = unpack('lleft/ltop/lright/lbottom', $buf);

        return array(
            'cw' => max(0, (int) ($r['right'] ?? 0) - (int) ($r['left'] ?? 0)),
            'ch' => max(0, (int) ($r['bottom'] ?? 0) - (int) ($r['top'] ?? 0)),
        );
    }

    public function openWebView(int $hwndMdiClient): void
    {
        if ($this->mdiWebView !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0) {
            AvisWinCtrl::mdiActivate($hwndMdiClient, $this->mdiWebView);
            $this->resize();
            return;
        }

        $this->mdiWebView = AvisWinCtrl::createMdiChild($hwndMdiClient, 'WebView2 Live HTML Preview', 80, 60, 640, 460, true);
        if ($this->mdiWebView === 0) {
            return;
        }
        self::enableClipChildren($this->mdiWebView);

        $rc = self::getChildClientSize($this->mdiWebView);
        $w  = max(200, $rc['cw'] - 8);
        $h  = max(160, $rc['ch'] - 8);

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 4, $w, $h);
        if ($this->hWv2View !== 0) {
            AvisWv2::showHead($this->hWv2View, true);
            $html = <<<'HTML'
<!doctype html>
<html>
<body style="background:#181a1f;color:#e6edf3;font-family:Segoe UI,sans-serif;padding:24px;">
  <h2 style="color:#58a6ff;margin-top:0;">CVBPHP v1.4 — Live WebView2 Head</h2>
  <p>Powered by <code>avis_wv2.dll</code> + <code>avis_wv2_head.dll</code> + <code>avis_wv2_headless.dll</code>.</p>
  <button onclick="window.chrome.webview.postMessage('PING_FROM_WV2')" style="padding:8px 16px;background:#238636;color:#fff;border:none;border-radius:6px;cursor:pointer;">
    Send WebMessage to PHP
  </button>
</body>
</html>
HTML;
            AvisWv2::setHtml($this->hWv2View, $html, true);
        }
    }

    public function appendLog(string $text): void
    {
        if ($this->hwndRichLog === 0 || $text === '') {
            return;
        }
        $normalized = str_replace(["\r\n", "\n"], "\r\n", $text);
		$current    = AvisWinCtrl::getText($this->hwndRichLog, 65536);
$updated    = $current . $normalized;
if (strlen($updated) > 28000) {
$updated = substr($updated, -22000);
}
AvisWinCtrl::setText($this->hwndRichLog, $updated);
AvisWin32::SendMessageA($this->hwndRichLog, 0x00B1, strlen($updated), strlen($updated));
AvisWin32::SendMessageA($this->hwndRichLog, 0x00B7, 0, 0);
}
/**
* @return int[]
*/
public function getWindowHandles(): array
{
return [$this->mdiFormDesign, $this->mdiCodeEditor, $this->mdiConsole];
}
}