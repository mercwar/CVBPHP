<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Menu, Toolbar, Designer, File, Console & Winsock2 Command Router
 * Location: programs\ide\CvbIdeCommandRouter.php
 */
final class CvbIdeCommandRouter
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    private static function menuConst(string $name): int
    {
        $fqn = CvbIdeMenuBuilder::class . '::' . $name;
        return defined($fqn) ? (int) constant($fqn) : -999999;
    }

    public function placeControl(string $vbType, string $caption = ''): void
    {
        $ctrl = $this->ide->designer->addControl($this->ide->children->mdiFormDesign, $vbType, $caption);
        $this->ensureEventStub($ctrl);
        $this->ide->docks->refreshControls($this->ide->designer->controls, $this->ide->designer->getSelected());
        $this->ide->frameManager->forceRepaintAll();
    }

    /**
     * @param array<string, mixed> $control
     */
    public function ensureEventStub(array $control): void
    {
        $name   = (string) $control['name'];
        $vbType = (string) $control['vbType'];
        $method = ($vbType === 'CommandButton') ? ($name . '_Click') : ($name . '_Change');

        if ($this->ide->activeFile === '') {
            $this->ide->codeBuffer = AvisRich::getText($this->ide->children->hwndRichCode, 65536);
        }
        if (str_contains($this->ide->codeBuffer, 'function ' . $method . '(')) {
            return;
        }

        $stub = <<<PHP

public function {$method}(): void
{
    AvisBox::show('CVBPHP Event', '{$method} fired!');
}
PHP;
        $this->ide->codeBuffer = rtrim($this->ide->codeBuffer) . "\r\n" . $stub . "\r\n";
        if ($this->ide->activeFile === '') {
            AvisRich::setText($this->ide->children->hwndRichCode, $this->ide->codeBuffer);
        }
    }

    public function handleCommand(int $ctrlId, int $notify): void
    {
        $hwndFrame = $this->ide->frameManager->hwndFrame;
        $hMenuBar  = $this->ide->frameManager->hMenuBar;
        $docks     = $this->ide->docks;
        $children  = $this->ide->children;
        $designer  = $this->ide->designer;
        $explorer  = $this->ide->explorer;

        switch ($ctrlId) {
            case self::menuConst('TB_BUTTON'):
                $this->placeControl('CommandButton');
                break;
            case self::menuConst('TB_TEXTBOX'):
                $this->placeControl('TextBox');
                break;
            case self::menuConst('TB_LABEL'):
                $this->placeControl('Label');
                break;
            case self::menuConst('TB_LISTBOX'):
                $this->placeControl('ListBox');
                break;
            case self::menuConst('TB_COMBOBOX'):
                $this->placeControl('ComboBox');
                break;
            case self::menuConst('TB_CHECKBOX'):
                $this->placeControl('CheckBox');
                break;

            case self::menuConst('CMD_VIEW_DESIGN'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiFormDesign);
                break;
            case self::menuConst('CMD_VIEW_CODE'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                break;
            case self::menuConst('CMD_VIEW_CONSOLE'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
                break;
            case self::menuConst('CMD_WEB_PREVIEW'):
                $children->openWebView($docks->hwndMdiClient);
                break;

            case self::menuConst('CMD_TILE_V'):
                AvisWinCtrl::mdiTile($docks->hwndMdiClient, false);
                $this->ide->frameManager->forceRepaintAll();
                break;
            case self::menuConst('CMD_TILE_H'):
                AvisWinCtrl::mdiTile($docks->hwndMdiClient, true);
                $this->ide->frameManager->forceRepaintAll();
                break;
            case self::menuConst('CMD_CASCADE'):
                AvisWinCtrl::mdiCascade($docks->hwndMdiClient);
                $this->ide->frameManager->forceRepaintAll();
                break;

            case self::menuConst('BTN_ADD_FILE'):
                $newName = trim(AvisWinCtrl::getText($docks->hwndNewFile, 256));
                if ($newName === '') {
                    $prompted = AvisDialog::inputBox(
                        $hwndFrame,
                        'New CVBPHP Module',
                        'Enter new file name (.avis or .php):',
                        'Module1.avis'
                    );
                    if ($prompted === null) {
                        break;
                    }
                    $newName = trim($prompted);
                }
                $created = $explorer->addNewFile($newName);
                if ($created !== '') {
                    $this->ide->activeFile = $created;
                    AvisRich::setText($children->hwndRichCode, AvisFio::readText($created));
                    AvisWinCtrl::setText($children->mdiCodeEditor, basename($created) . ' [Code]');
                    AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                }
                break;

            case self::menuConst('BTN_REM_FILE'):
                $removed = $explorer->removeSelectedBuildFile();
                if ($removed !== '' && $this->ide->activeFile === $removed) {
                    $this->ide->activeFile = '';
                    AvisRich::setText($children->hwndRichCode, $this->ide->codeBuffer);
                    AvisWinCtrl::setText($children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                }
                break;

            case self::menuConst('CMD_REFRESH_TREE'):
                $explorer->refresh();
                break;

            case CvbIdeDocks::TREE_FILES:
                if ($notify === 1 || $notify === 2) {
                    $file = $explorer->getSelectedFile();
                    if ($file !== '') {
                        $this->ide->activeFile = $file;
                        AvisRich::setText($children->hwndRichCode, AvisFio::readText($file));
                        AvisWinCtrl::setText($children->mdiCodeEditor, basename($file) . ' [Code]');
                        AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                    }
                }
                break;

            case CvbIdeDocks::LIST_CONTROLS:
                if ($notify === 1) {
                    $designer->selectIndex(AvisWinCtrl::getSelIndex($docks->hwndCtrlList));
                    $docks->syncPropertyValue($designer->getSelected());
                }
                break;

            case CvbIdeDocks::COMBO_PROP:
                if ($notify === 1) {
                    $docks->syncPropertyValue($designer->getSelected());
                }
                break;

            case CvbIdeDocks::BTN_APPLY_PROP:
                $prop = $docks->getSelectedPropertyName();
                $val  = AvisWinCtrl::getText($docks->hwndPropVal, 1024);
                $designer->updateProperty($prop, $val);
                $docks->refreshControls($designer->controls, $designer->getSelected());
                $this->ide->frameManager->forceRepaintAll();
                break;

            case self::menuConst('CMD_EVENT_SUB'):
                $sel = $designer->getSelected();
                if ($sel !== null) {
                    $this->ide->activeFile = '';
                    $this->ensureEventStub($sel);
                    AvisWinCtrl::setText($children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                    AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                }
                break;

            case self::menuConst('CMD_CLEAR_FORM'):
                $designer->clearAll();
                $docks->refreshControls($designer->controls, null);
                $this->ide->frameManager->forceRepaintAll();
                break;

            case self::menuConst('CMD_SAVE'):
                $text = AvisRich::getText($children->hwndRichCode, 65536);
                if ($this->ide->activeFile !== '') {
                    AvisFio::writeText($this->ide->activeFile, $text);
                    $children->appendLog("[SAVE] Wrote {$this->ide->activeFile}\r\n");
                } else {
                    $this->ide->codeBuffer = $text;
                    $outAvis = $this->ide->buildsDir . '\\Form1.avis';
                    $designer->compileAvis($outAvis, $this->ide->codeBuffer);
                    $explorer->refresh();
                    $children->appendLog("[BUILD] Compiled {$outAvis}\r\n");
                }
                break;

            case self::menuConst('CMD_RUN'):
                if ($this->ide->activeFile === '') {
                    $this->ide->codeBuffer = AvisRich::getText($children->hwndRichCode, 65536);
                }
                $outAvis = $this->ide->buildsDir . '\\Form1.avis';
                $designer->compileAvis($outAvis, $this->ide->codeBuffer);
                $explorer->refresh();
                $children->appendLog("[RUN] Launching {$outAvis}\r\n");
                AvisWin32::ShellExecuteA(0, 'open', $outAvis, '', $this->ide->buildsDir, 1);
                break;

            case CvbIdeMdiChildren::BTN_SEND_DOS:
                $raw = trim(AvisWinCtrl::getText($children->hwndRichPrompt, 32768));
                if ($raw !== '') {
                    AvisWinCtrl::setText($children->hwndRichPrompt, '');
                    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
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
break;
case self::menuConst('BTN_WS2_GET'):
AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
$children->appendLog("[WS2] Outbound HTTP GET -> example.com:80...\r\n");
$resp  = AvisWs2::httpGet('example.com', '/', 80, 3500);
$first = strtok($resp, "\r\n") ?: 'No response';
$children->appendLog("[WS2] Response: {$first} (" . strlen($resp) . " bytes)\r\n");
break;
case self::menuConst('CMD_WS2_IPIFY'):
AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
$children->appendLog("[WS2] Outbound HTTP GET -> api.ipify.org:80...\r\n");
$resp = AvisWs2::httpGet('api.ipify.org', '/?format=json', 80, 3500);
$body = ($resp !== '' && str_contains($resp, "\r\n\r\n")) ? trim(explode("\r\n\r\n", $resp, 2)[1]) : 'No response';
$children->appendLog("[WS2] Public IP JSON: {$body}\r\n");
break;
case self::menuConst('BTN_CLEAR_LOG'):
AvisWinCtrl::setText($children->hwndRichLog, '');
break;
case self::menuConst('CMD_ABOUT'):
$details = implode("\r\n", [
'Runtime Architecture : Windows 11 x64 | MSVC | PHP 8.5 NTS x64 (Zero FFI)',
'Visual Workspace     : Dark-Mode MDI Frame + Child Windows (avis_winctrl.dll)',
'Native Menu Engine   : avis_menu.dll (Bar Handle: 0x' . dechex($hMenuBar) . ')',
'Code & Lexer Surface : Scintilla / Lexilla PHP + RichEdit (avis_rich.dll)',
'Embedded Browser     : WebView2 3-DLL Suite (avis_wv2.dll)',
'Live Console & Net   : Background DOS + Outbound Winsock2 (' . (AvisWs2::init() ? 'ONLINE' : 'OFFLINE') . ')',
'MDI Frame Handle     : 0x' . dechex($hwndFrame),
]);
AvisDialog::showAbout(
$hwndFrame,
'CVBPHP Studio IDE',
'Version 1.4',
'Visual Basic-Style Native Win32 IDE for AVIS',
$details
);
break;
case self::menuConst('CMD_EXIT'):
AvisWinCtrl::destroy($hwndFrame);
break;
}
}
}