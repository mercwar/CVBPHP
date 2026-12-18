<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbIdeConsoleChild.php';
require_once __DIR__ . '\\CvbCodeEditorMenuBar.php';

/**
 * CVBPHP v1.4 — MDI Child Windows Coordinator (Form Designer, Code Editor & WebView2)
 * Location: programs\ide\CvbIdeMdiChildren.php
 */
final class CvbIdeMdiChildren
{
    public const RICH_CODE    = 310;
    public const RICH_LOG     = CvbIdeConsoleChild::RICH_LOG;
    public const RICH_PROMPT  = CvbIdeConsoleChild::RICH_PROMPT;
    public const BTN_SEND_DOS = CvbIdeConsoleChild::BTN_SEND_DOS;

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

    public CvbIdeConsoleChild $consoleChild;
    public ?CvbCodeEditorMenuBar $editorMenuBar = null;

    private string $buildsDir;
    private int $lastCodeCw = -1;
    private int $lastCodeCh = -1;
    private int $lastWebCw  = -1;
    private int $lastWebCh  = -1;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir    = $buildsDir;
        $this->consoleChild = new CvbIdeConsoleChild();
    }

    public function spawnAll(int $hwndMdiClient, string $initialCode): void
    {
        // 1. Form1 Designer MDI Child
        $this->mdiFormDesign = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Design]', 10, 10, 430, 390, true);
        self::enableClipChildren($this->mdiFormDesign);
        AvisTracker::bind('MDI_FORM_DESIGN', $this->mdiFormDesign);

        // 2. Scintilla / RichEdit Code Editor MDI Child + Top Menu Bar
        $this->mdiCodeEditor = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Code]', 450, 10, 420, 390, true);
        self::enableClipChildren($this->mdiCodeEditor);

        $topBarH = CvbCodeEditorMenuBar::BAR_HEIGHT; // 24px
        $this->hwndRichCode = AvisRich::create($this->mdiCodeEditor, self::RICH_CODE, 4, $topBarH + 2, 396, 320, false, 'php');
        AvisRich::setText($this->hwndRichCode, $initialCode);

        $this->editorMenuBar = new CvbCodeEditorMenuBar();
        $this->editorMenuBar->attach($this->mdiCodeEditor, $this->hwndRichCode);

        AvisTracker::bind('MDI_CODE_EDITOR', $this->mdiCodeEditor);

        // 3. DOS & Outbound Winsock2 Console MDI Child
        $this->consoleChild->spawn($hwndMdiClient);
        $this->mdiConsole      = $this->consoleChild->mdiConsole;
        $this->hwndRichLog     = $this->consoleChild->hwndRichLog;
        $this->hwndRichPrompt  = $this->consoleChild->hwndRichPrompt;
        $this->hwndBtnSendDos  = $this->consoleChild->hwndBtnSendDos;
        $this->hwndBtnWs2Get   = $this->consoleChild->hwndBtnWs2Get;
        $this->hwndBtnClearLog = $this->consoleChild->hwndBtnClearLog;

        $this->resize(true);
    }

    public function resize(bool $force = false): void
    {
        // 1. Code Editor child (stays below the 24px menu bar using AvisWinCtrl::setBounds)
        if ($this->mdiCodeEditor !== 0 && $this->hwndRichCode !== 0 && !self::isMinimized($this->mdiCodeEditor)) {
            $rc = self::getChildClientSize($this->mdiCodeEditor);
            if ($rc['cw'] > 20 && $rc['ch'] > 40 && ($force || $rc['cw'] !== $this->lastCodeCw || $rc['ch'] !== $this->lastCodeCh)) {
                $this->lastCodeCw = $rc['cw'];
                $this->lastCodeCh = $rc['ch'];

                $topOffset = CvbCodeEditorMenuBar::BAR_HEIGHT + 2; // 26px
                $codeW     = max(60, $rc['cw'] - 8);
                $codeH     = max(40, $rc['ch'] - $topOffset - 4);

                AvisWinCtrl::setBounds($this->hwndRichCode, 4, $topOffset, $codeW, $codeH);
                AvisWin32::InvalidateRect($this->hwndRichCode, 0, true);
            }
        }

        // 2. Console MDI child
        $this->consoleChild->resize($force);

        // 3. WebView2 Live Preview child
        if ($this->mdiWebView !== 0 && $this->hWv2View !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0 && !self::isMinimized($this->mdiWebView)) {
            $rc = self::getChildClientSize($this->mdiWebView);
            if ($rc['cw'] > 20 && $rc['ch'] > 20 && ($force || $rc['cw'] !== $this->lastWebCw || $rc['ch'] !== $this->lastWebCh)) {
                $this->lastWebCw = $rc['cw'];
                $this->lastWebCh = $rc['ch'];
                if (method_exists(AvisWv2::class, 'resizeHead')) {
                    AvisWv2::resizeHead($this->hWv2View, 4, 4, $rc['cw'] - 8, $rc['ch'] - 8);
                }
            }
        }
    }

    public function openWebView(int $hwndMdiClient): void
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
        self::enableClipChildren($this->mdiWebView);

        $rc = self::getChildClientSize($this->mdiWebView);
        $w  = max(200, $rc['cw'] - 8);
        $h  = max(160, $rc['ch'] - 8);

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 4, $w, $h);
        if ($this->hWv2View !== 0) {
            AvisWv2::showHead($this->hWv2View, true);
            $lt = chr(60);
            $html = $lt . '!doctype html>' . $lt . 'html>' . $lt . 'body style="background:#181a1f;color:#e6edf3;font-family:Segoe UI,sans-serif;padding:24px;">'
                  . $lt . 'h2 style="color:#58a6ff;margin-top:0;">CVBPHP v1.4 — Live WebView2 Head' . $lt . '/h2>'
                  . $lt . 'p>Powered by avis_wv2.dll' . $lt . '/p>'
                  . $lt . 'button onclick="window.chrome.webview.postMessage(\'PING_FROM_WV2\')" style="padding:8px 16px;background:#238636;color:#fff;border:none;border-radius:6px;cursor:pointer;">Send WebMessage to PHP' . $lt . '/button>'
                  . $lt . '/body>' . $lt . '/html>';
            AvisWv2::setHtml($this->hWv2View, $html, true);
        }
    }

    public function appendLog(string $text): void
    {
        $this->consoleChild->appendLog($text);
    }

    /**
     * @return int[]
     */
    public function getWindowHandles(): array
    {
        return array($this->mdiFormDesign, $this->mdiCodeEditor, $this->mdiConsole);
    }

    public static function enableClipChildren(int $hwnd): void
    {
        if ($hwnd === 0) {
            return;
        }
        $st = (int) AvisWin32::GetWindowLongPtrA($hwnd, -16);
        AvisWin32::SetWindowLongPtrA($hwnd, -16, $st | 0x02000000 | 0x04000000);
    }

    public static function isMinimized(int $hwnd): bool
    {
        if ($hwnd === 0) {
            return false;
        }
        $st = (int) AvisWin32::GetWindowLongPtrA($hwnd, -16);
        return (($st & 0x20000000) !== 0);
    }

    /**
     * @return array{cw: int, ch: int}
     */
    public static function getChildClientSize(int $hwnd): array
    {
        if ($hwnd === 0) {
            return ['cw' => 0, 'ch' => 0];
        }

        $wr = AvisRegState::getWindowRect($hwnd);
        $cw = (int) ($wr['w'] ?? 0) - 16;
        $ch = (int) ($wr['h'] ?? 0) - 38;

        return [
            'cw' => max(0, $cw),
            'ch' => max(0, $ch),
        ];
    }
}
