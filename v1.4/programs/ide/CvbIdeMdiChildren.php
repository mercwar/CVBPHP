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

    public int $mdiFormDesign  = 0;
    public int $mdiCodeEditor  = 0;
    public int $mdiConsole     = 0;
    public int $mdiWebView     = 0;

    public int $hwndRichCode   = 0;
    public int $hwndRichLog    = 0;
    public int $hwndRichPrompt = 0;
    public int $hWv2View       = 0;

    private string $buildsDir;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir = $buildsDir;
    }

    public function spawnAll(int $hwndMdiClient, string $initialCode): void
    {
        // 1. Form1 Designer MDI Child
        $this->mdiFormDesign = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Design]', 10, 10, 430, 390, true);
        AvisTracker::bind('MDI_FORM_DESIGN', $this->mdiFormDesign);

        // 2. Scintilla / RichEdit Code Editor MDI Child
        $this->mdiCodeEditor = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Code]', 450, 10, 420, 390, true);
        $this->hwndRichCode  = AvisRich::create($this->mdiCodeEditor, self::RICH_CODE, 6, 6, 396, 340, false, 'php');
        AvisRich::setText($this->hwndRichCode, $initialCode);
        AvisTracker::bind('MDI_CODE_EDITOR', $this->mdiCodeEditor);

        // 3. DOS & Outbound Winsock2 Console MDI Child
        $this->mdiConsole = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Console [DOS + Outbound WS2]', 10, 410, 860, 365, true);
        $this->hwndRichLog = AvisWinCtrl::createControl(
            $this->mdiConsole,
            'EDIT',
            self::RICH_LOG,
            '',
            8,
            8,
            830,
            165,
            0x00200844 | 0x00100000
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
            0x00200044 | 0x00100000
        );

        AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::BTN_SEND_DOS, 'Send DOS / Batch', 8, 263, 175, 28);
        AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_WS2_GET, 'WS2 HTTP GET Test', 191, 263, 165, 28);
        AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_CLEAR_LOG, 'Clear Console', 364, 263, 130, 28);
        AvisTracker::bind('MDI_CONSOLE', $this->mdiConsole);
    }

    public function openWebView(int $hwndMdiClient): void
    {
        if ($this->mdiWebView !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0) {
            AvisWinCtrl::mdiActivate($hwndMdiClient, $this->mdiWebView);
            return;
        }

        $this->mdiWebView = AvisWinCtrl::createMdiChild($hwndMdiClient, 'WebView2 Live HTML Preview', 80, 60, 640, 460, true);
        if ($this->mdiWebView === 0) {
            return;
        }

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 4, 620, 415);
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
