<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — DOS Console, Winsock2, About & Exit Handler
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
        $hwndFrame = $this->ide->frameManager->hwndFrame;
        $hMenuBar  = $this->ide->frameManager->hMenuBar;
        $docks     = $this->ide->docks;
        $children  = $this->ide->children;

        switch ($ctrlId) {
            case CvbIdeMdiChildren::BTN_SEND_DOS:
                $raw = trim(AvisWinCtrl::getText($children->hwndRichPrompt, 32768));
                if ($raw !== '') {
                    AvisWinCtrl::setText($children->hwndRichPrompt, '');
                    $lines = preg_split('/\r\n|\r|\n/', $raw);
                    if (!is_array($lines)) {
                        $lines = array();
                    }
                    foreach ($lines as $line) {
                        $cmd = trim($line);
                        if ($cmd === '') {
                            continue;
                        }
                        $children->appendLog("> {$cmd}\r\n");
                        if (AvisConsole::isRunning()) {
                            AvisConsole::send($cmd);
                        } else {
                            $out = shell_exec('cmd.exe /c ' . $cmd . ' 2>&1');
                            if (is_string($out) && $out !== '') {
                                $children->appendLog($out . "\r\n");
                            }
                        }
                    }
                }
                return true;

            case CvbIdeCommandRouter::menuConst('BTN_WS2_GET'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
                $children->appendLog("[WS2] Outbound HTTP GET -> example.com:80...\r\n");
                $resp  = AvisWs2::httpGet('example.com', '/', 80, 3500);
                $first = strtok($resp, "\r\n") ?: 'No response';
                $children->appendLog("[WS2] Response: {$first} (" . strlen($resp) . " bytes)\r\n");
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_WS2_IPIFY'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
                $children->appendLog("[WS2] Outbound HTTP GET -> api.ipify.org:80...\r\n");
                $resp = AvisWs2::httpGet('api.ipify.org', '/?format=json', 80, 3500);
                $body = ($resp !== '' && str_contains($resp, "\r\n\r\n")) ? trim(explode("\r\n\r\n", $resp, 2)[1]) : 'No response';
                $children->appendLog("[WS2] Public IP JSON: {$body}\r\n");
                return true;

            case CvbIdeCommandRouter::menuConst('BTN_CLEAR_LOG'):
                AvisWinCtrl::setText($children->hwndRichLog, '');
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_ABOUT'):
                $details = implode("\r\n", array(
                    'Runtime Architecture : Windows 11 x64 | MSVC | PHP 8.5 NTS x64 (Zero FFI)',
                    'Visual Workspace     : Dark-Mode MDI Frame + Child Windows (avis_winctrl.dll)',
                    'Native Menu Engine   : avis_menu.dll (Bar Handle: 0x' . dechex($hMenuBar) . ')',
                    'Code & Lexer Surface : Scintilla / Lexilla PHP + RichEdit (avis_rich.dll)',
                    'Embedded Browser     : WebView2 3-DLL Suite (avis_wv2.dll)',
                    'Live Console & Net   : Background DOS + Outbound Winsock2 (' . (AvisWs2::init() ? 'ONLINE' : 'OFFLINE') . ')',
                    'MDI Frame Handle     : 0x' . dechex($hwndFrame),
                ));
                AvisDialog::showAbout(
                    $hwndFrame,
                    'CVBPHP Studio IDE',
                    'Version 1.4',
                    'Visual Basic-Style Native Win32 IDE for AVIS',
                    $details
                );
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_EXIT'):
                AvisWinCtrl::destroy($hwndFrame);
                return true;
        }

        return false;
    }
}
