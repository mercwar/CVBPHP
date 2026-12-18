<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Console DOS Command & Outbound WS2 HTTP Handler
 * Location: programs\ide\CvbIdeConsoleNetHandler.php
 */
final class CvbIdeConsoleNetHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function handle(int $ctrlId): bool
    {
        if ($ctrlId === CvbIdeConsoleChild::BTN_SEND_DOS) {
            $this->executePromptCommand();
            return true;
        }

        if ($ctrlId === CvbIdeMenuBuilder::BTN_WS2_GET) {
            $this->runWs2Probe();
            return true;
        }

        if ($ctrlId === CvbIdeMenuBuilder::BTN_CLEAR_LOG) {
            $this->clearConsole();
            return true;
        }

        return false;
    }

    public function executePromptCommand(): void
    {
        $hwndPrompt = $this->ide->children->hwndRichPrompt;
        if ($hwndPrompt === 0) {
            return;
        }

        $raw = AvisWinCtrl::getText($hwndPrompt, 4096);
        $cmd = trim((string) preg_replace('/^\s*>\s*/', '', $raw));

        AvisWinCtrl::setText($hwndPrompt, '');

        if ($cmd === '') {
            return;
        }

        $this->ide->children->appendLog("\r\n> {$cmd}\r\n");

        if (strcasecmp($cmd, 'cls') === 0 || strcasecmp($cmd, 'clear') === 0) {
            $this->clearConsole();
            return;
        }

        if (!AvisConsole::isRunning()) {
            AvisConsole::start(dirname(__DIR__, 2));
        }

        if (AvisConsole::isRunning()) {
            AvisConsole::send($cmd . "\r\n");
            for ($i = 0; $i < 8; $i++) {
                AvisWin32::Sleep(15);
                $out = AvisConsole::readOutput(16384);
                if ($out !== '') {
                    $this->ide->children->appendLog($out);
                }
            }
        } else {
            $workDir = dirname(__DIR__, 2);
            $out     = (string) shell_exec('cmd /c cd /d "' . $workDir . '" && ' . $cmd . ' 2>&1');
            if ($out !== '') {
                $this->ide->children->appendLog($out . "\r\n");
            }
        }
    }

    public function clearConsole(): void
    {
        AvisConsole::clear();
        $hwndLog = $this->ide->children->hwndRichLog;
        if ($hwndLog !== 0) {
            AvisWinCtrl::setText($hwndLog, '');
        }
    }

    private function runWs2Probe(): void
    {
        $this->ide->children->appendLog("\r\n[WS2] GET http://example.com ...\r\n");
        $resp = AvisWs2::httpGet('example.com', '/', 80, 3000);
        if ($resp === '') {
            $this->ide->children->appendLog("[WS2] No response or connection timed out.\r\n");
            return;
        }
        $preview = substr($resp, 0, 1200);
        $this->ide->children->appendLog($preview . "\r\n");
    }
}
