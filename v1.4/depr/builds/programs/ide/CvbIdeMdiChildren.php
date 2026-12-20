<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbIdeConsoleChild.php';
require_once __DIR__ . '\\CvbCodeEditorMenuBar.php';
require_once __DIR__ . '\\CvbIdeWebViewChild.php';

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
    public CvbIdeWebViewChild $webViewChild;
    public ?CvbCodeEditorMenuBar $editorMenuBar = null;

    private string $buildsDir;
    private int $lastCodeCw = -1;
    private int $lastCodeCh = -1;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir    = $buildsDir;
        $this->consoleChild = new CvbIdeConsoleChild();
        $this->webViewChild = new CvbIdeWebViewChild($buildsDir);
    }

    public function spawnAll(int $hwndMdiClient, string $initialCode): void
    {
        $this->mdiFormDesign = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Design]', 10, 10, 430, 390, true);
        self::enableClipChildren($this->mdiFormDesign);
        AvisTracker::bind('MDI_FORM_DESIGN', $this->mdiFormDesign);

        $this->mdiCodeEditor = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Form1.cvbphp [Code]', 450, 10, 420, 390, true);
        self::enableClipChildren($this->mdiCodeEditor);

        $topBarH = CvbCodeEditorMenuBar::BAR_HEIGHT;
        $this->hwndRichCode = AvisRich::create($this->mdiCodeEditor, self::RICH_CODE, 4, $topBarH + 2, 396, 320, false, 'php');
        AvisRich::setText($this->hwndRichCode, $initialCode);

        $this->editorMenuBar = new CvbCodeEditorMenuBar();
        $this->editorMenuBar->attach($this->mdiCodeEditor, $this->hwndRichCode);

        AvisTracker::bind('MDI_CODE_EDITOR', $this->mdiCodeEditor);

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
        if ($this->mdiCodeEditor !== 0 && $this->hwndRichCode !== 0 && !self::isMinimized($this->mdiCodeEditor)) {
            $rc = self::getChildClientSize($this->mdiCodeEditor);
            if ($rc['cw'] > 20 && $rc['ch'] > 40 && ($force || $rc['cw'] !== $this->lastCodeCw || $rc['ch'] !== $this->lastCodeCh)) {
                $this->lastCodeCw = $rc['cw'];
                $this->lastCodeCh = $rc['ch'];

                $topOffset = CvbCodeEditorMenuBar::BAR_HEIGHT + 2;
                $codeW     = max(60, $rc['cw'] - 8);
                $codeH     = max(40, $rc['ch'] - $topOffset - 4);

                AvisWinCtrl::setBounds($this->hwndRichCode, 4, $topOffset, $codeW, $codeH);
                AvisWin32::InvalidateRect($this->hwndRichCode, 0, true);
            }
        }

        $this->consoleChild->resize($force);
        $this->webViewChild->resize($force);
    }

    public function openWebView(int $hwndMdiClient): void
    {
        $this->webViewChild->open($hwndMdiClient);
        $this->mdiWebView = $this->webViewChild->mdiWebView;
        $this->hWv2View   = $this->webViewChild->hWv2View;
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
        $handles = array($this->mdiFormDesign, $this->mdiCodeEditor, $this->mdiConsole);
        if ($this->mdiWebView !== 0) {
            $handles[] = $this->mdiWebView;
        }
        return $handles;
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
            return array('cw' => 0, 'ch' => 0);
        }

        $wr = AvisRegState::getWindowRect($hwnd);
        $cw = (int) ($wr['w'] ?? 0) - 16;
        $ch = (int) ($wr['h'] ?? 0) - 38;

        return array(
            'cw' => max(0, $cw),
            'ch' => max(0, $ch),
        );
    }
}
