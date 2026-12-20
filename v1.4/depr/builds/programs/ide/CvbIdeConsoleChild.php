<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — DOS & Outbound Winsock2 Console MDI Child Manager
 * Location: programs\ide\CvbIdeConsoleChild.php
 */
final class CvbIdeConsoleChild
{
    public const RICH_LOG     = 320;
    public const RICH_PROMPT  = 321;
    public const BTN_SEND_DOS = 322;

    public int $mdiConsole      = 0;
    public int $hwndRichLog     = 0;
    public int $hwndRichPrompt  = 0;
    public int $hwndBtnSendDos  = 0;
    public int $hwndBtnWs2Get   = 0;
    public int $hwndBtnClearLog = 0;

    private int $hwndMdiClient = 0;
    private int $lastCw        = -1;
    private int $lastCh        = -1;

    public function spawn(int $hwndMdiClient): void
    {
        $this->hwndMdiClient = $hwndMdiClient;
        $clip = 0x04000000; // WS_CLIPSIBLINGS

        $this->mdiConsole = AvisWinCtrl::createMdiChild($hwndMdiClient, 'Console [DOS + Outbound WS2]', 10, 410, 820, 280, true);
        CvbIdeMdiChildren::enableClipChildren($this->mdiConsole);

        // Top bar: command input + 3 buttons
        $this->hwndRichPrompt = AvisWinCtrl::createControl(
            $this->mdiConsole,
            'EDIT',
            self::RICH_PROMPT,
            '',
            8,
            6,
            530,
            24,
            0x0080 | 0x00800000 | $clip
        );

        $this->hwndBtnSendDos  = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::BTN_SEND_DOS, 'Send', 544, 6, 76, 24, $clip);
        $this->hwndBtnWs2Get   = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_WS2_GET, 'WS2 GET', 626, 6, 88, 24, $clip);
        $this->hwndBtnClearLog = AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', CvbIdeMenuBuilder::BTN_CLEAR_LOG, 'Clear', 718, 6, 72, 24, $clip);

        // Output log below the top bar
        $this->hwndRichLog = AvisWinCtrl::createControl(
            $this->mdiConsole,
            'EDIT',
            self::RICH_LOG,
            '',
            8,
            36,
            782,
            196,
            0x00200844 | $clip
        );

        AvisTracker::bind('MDI_CONSOLE', $this->mdiConsole);

        $workDir = dirname(__DIR__, 2);
        if (AvisConsole::start($workDir)) {
            $pid = AvisConsole::getPid();
            $this->appendLog("=== CVBPHP v1.4 Studio Online | DOS PID: {$pid} | Ready ===\r\n");
        } else {
            $this->appendLog("=== CVBPHP v1.4 Console Ready (Fallback Shell Mode) ===\r\n");
        }

        $this->resize(true);
    }

    public function resize(bool $force = false): void
    {
        if ($this->mdiConsole === 0 || CvbIdeMdiChildren::isMinimized($this->mdiConsole)) {
            return;
        }

        $cs = AvisRegState::getClientSize($this->mdiConsole);
        $cw = (int) ($cs['cw'] ?? 0);
        $ch = (int) ($cs['ch'] ?? 0);

        if ($cw <= 0 || $ch <= 0) {
            $wr = AvisRegState::getWindowRect($this->mdiConsole);
            $cw = (int) ($wr['w'] ?? 0) - 16;
            $ch = (int) ($wr['h'] ?? 0) - 38;
        }

        if ($cw < 200 || $ch < 100) {
            return;
        }

        if (!$force && $cw === $this->lastCw && $ch === $this->lastCh) {
            return;
        }

        $this->lastCw = $cw;
        $this->lastCh = $ch;

        $pad    = 8;
        $topY   = 6;
        $barH   = 24;
        $gap    = 6;
        $logY   = $topY + $barH + $gap; // 36

        $innerW = max(160, $cw - ($pad * 2));
        $logH   = max(40, $ch - $logY - $pad);

        $wSend   = 76;
        $wWs2    = 88;
        $wClear  = 72;
        $btnsTot = $wSend + $wWs2 + $wClear + ($gap * 3);

        $promptW = max(80, $innerW - $btnsTot);
        $xSend   = $pad + $promptW + $gap;
        $xWs2    = $xSend + $wSend + $gap;
        $xClear  = $xWs2 + $wWs2 + $gap;

        if ($this->hwndRichPrompt !== 0) {
            AvisWinCtrl::setBounds($this->hwndRichPrompt, $pad, $topY, $promptW, $barH);
        }
        if ($this->hwndBtnSendDos !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnSendDos, $xSend, $topY, $wSend, $barH);
        }
        if ($this->hwndBtnWs2Get !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnWs2Get, $xWs2, $topY, $wWs2, $barH);
        }
        if ($this->hwndBtnClearLog !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnClearLog, $xClear, $topY, $wClear, $barH);
        }
        if ($this->hwndRichLog !== 0) {
            AvisWinCtrl::setBounds($this->hwndRichLog, $pad, $logY, $innerW, $logH);
        }

        AvisWin32::InvalidateRect($this->mdiConsole, 0, true);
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
}
