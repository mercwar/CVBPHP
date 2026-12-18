<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Main MDI Studio IDE Coordinator & Event Loop
 * Location: programs\ide\CvbMdiIde.php
 */
final class CvbMdiIde
{
    private string $rootDir;
    private string $buildsDir;

    private CvbFormDesigner $designer;
    private CvbProjectExplorer $explorer;
    private CvbIdeDocks $docks;
    private CvbIdeMdiChildren $children;

    private int $hwndFrame = 0;
    private int $hMenuBar  = 0;

    private string $codeBuffer = '';
    private string $activeFile = '';

    public function __construct(string $rootDir)
    {
        $this->rootDir   = rtrim($rootDir, "\\/");
        $this->buildsDir = $this->rootDir . '\\programs\\builds';
        AvisRoot::ensureDir($this->buildsDir);

        $this->designer = new CvbFormDesigner();
        $this->explorer = new CvbProjectExplorer($this->rootDir);
        $this->docks    = new CvbIdeDocks();
        $this->children = new CvbIdeMdiChildren($this->buildsDir);

        $this->codeBuffer = <<<'PHP'
public function Form_Load(): void
{
    // Runs automatically when Form1 opens
    AvisWinCtrl::setText($this->controls['txtTextbox1'], 'CVBPHP v1.4 Dark MDI Ready');
}
PHP;
    }

    public function run(): void
    {
        AvisIcon::setAppUserModelId('Mercwar.CVBPHP.IDE.v14');

        $this->hwndFrame = AvisWinCtrl::createMdiFrame(
            'CVBPHP v1.4 — Visual Studio IDE for AVIS',
            20,
            10,
            1480,
            910,
            0,
            true
        );

        if ($this->hwndFrame === 0) {
            AvisBox::show('IDE Boot Error', 'AvisWinCtrl::createMdiFrame returned 0.');
            return;
        }

        AvisTracker::bind('CVB_MDI_FRAME', $this->hwndFrame);

        $icoPath = AvisIcon::syncFromAssets($this->rootDir);
        AvisIcon::ApplyAppIcon($this->hwndFrame, $icoPath);

        $hwndTray = AvisTray::create($this->hwndFrame, $icoPath, 'CVBPHP IDE v1.4');
        if ($hwndTray !== 0) {
            AvisTracker::bind('CVB_TRAY_SINK', $hwndTray);
        }

        $this->hMenuBar = CvbIdeMenuBuilder::buildAndAttach($this->hwndFrame);
        $this->docks->build($this->hwndFrame);
        $this->children->spawnAll($this->docks->hwndMdiClient, $this->codeBuffer);
        $this->explorer->attachTree($this->docks->hwndTree);

        AvisConsole::start($this->rootDir, 0);
        AvisConsole::attach($this->hwndFrame, 1);
        AvisWs2::init();

        $pid = AvisConsole::getPid();
        $this->children->appendLog("=== CVBPHP v1.4 Studio Online | DOS PID: {$pid} | Native Menu + Outbound WS2 Ready ===\r\n");

        $this->placeControl('TextBox', 'Hello CVBPHP!');
        $this->placeControl('CommandButton', 'Run Action');
        AvisWinCtrl::mdiTile($this->docks->hwndMdiClient, false);

        AvisWinCtrl::show($this->hwndFrame, 5);
        $this->forceRepaintAll();

        while ((int) AvisWin32::IsWindow($this->hwndFrame) !== 0) {
            if (AvisWinCtrl::pumpMessages($this->docks->hwndMdiClient, 64) < 0) {
                break;
            }

            $targets = array_merge([$this->hwndFrame], $this->children->getWindowHandles());
            foreach ($targets as $targetHwnd) {
                if ($targetHwnd === 0) {
                    continue;
                }
                while (($cmd = AvisWinCtrl::popCommand($targetHwnd)) !== null) {
                    $this->handleCommand($cmd['ctrlId'], $cmd['notifyCode']);
                }
            }

            $dosOut = AvisConsole::readOutput(16384);
            if ($dosOut !== '') {
                $this->children->appendLog($dosOut);
            }

            if ($this->children->hWv2View !== 0) {
                AvisWv2::pumpEvents(8);
            }

            AvisWin32::Sleep(10);
        }

        AvisTray::remove();

        if ($this->hMenuBar !== 0) {
            AvisMenu::destroy($this->hMenuBar);
        }
    }




    private function placeControl(string $vbType, string $caption = ''): void
    {
        $ctrl = $this->designer->addControl($this->children->mdiFormDesign, $vbType, $caption);
        $this->ensureEventStub($ctrl);
        $this->docks->refreshControls($this->designer->controls, $this->designer->getSelected());
        $this->forceRepaintAll();
    }

    private function ensureEventStub(array $control): void
    {
        $name   = (string) $control['name'];
        $vbType = (string) $control['vbType'];
        $method = ($vbType === 'CommandButton') ? ($name . '_Click') : ($name . '_Change');

        if ($this->activeFile === '') {
            $this->codeBuffer = AvisRich::getText($this->children->hwndRichCode, 65536);
        }
        if (str_contains($this->codeBuffer, 'function ' . $method . '(')) {
            return;
        }

        $stub = <<<PHP

public function {$method}(): void
{
    AvisBox::show('CVBPHP Event', '{$method} fired!');
}
PHP;
        $this->codeBuffer = rtrim($this->codeBuffer) . "\r\n" . $stub . "\r\n";
        if ($this->activeFile === '') {
            AvisRich::setText($this->children->hwndRichCode, $this->codeBuffer);
        }
    }

    private function forceRepaintAll(): void
    {
        $handles = array_merge(
            [$this->hwndFrame, $this->docks->hwndMdiClient, $this->docks->hwndTree],
            $this->children->getWindowHandles()
        );
        foreach ($handles as $h) {
            if ($h !== 0) {
                AvisWin32::InvalidateRect($h, 0, 1);
                AvisWin32::UpdateWindow($h);
            }
        }
        if ($this->hwndFrame !== 0 && $this->hMenuBar !== 0) {
            AvisMenu::redrawBar($this->hwndFrame);
        }
    }
    private function handleCommand(int $ctrlId, int $notify): void
    {
        switch ($ctrlId) {
            case CvbIdeMenuBuilder::TB_BUTTON:
                $this->placeControl('CommandButton');
                break;
            case CvbIdeMenuBuilder::TB_TEXTBOX:
                $this->placeControl('TextBox');
                break;
            case CvbIdeMenuBuilder::TB_LABEL:
                $this->placeControl('Label');
                break;
            case CvbIdeMenuBuilder::TB_LISTBOX:
                $this->placeControl('ListBox');
                break;
            case CvbIdeMenuBuilder::TB_COMBOBOX:
                $this->placeControl('ComboBox');
                break;
            case CvbIdeMenuBuilder::TB_CHECKBOX:
                $this->placeControl('CheckBox');
                break;

            case CvbIdeMenuBuilder::CMD_VIEW_DESIGN:
                AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiFormDesign);
                break;
            case CvbIdeMenuBuilder::CMD_VIEW_CODE:
                AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiCodeEditor);
                break;
            case CvbIdeMenuBuilder::CMD_VIEW_CONSOLE:
                AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiConsole);
                break;
            case CvbIdeMenuBuilder::CMD_WEB_PREVIEW:
                $this->children->openWebView($this->docks->hwndMdiClient);
                break;

            case CvbIdeMenuBuilder::CMD_TILE_V:
                AvisWinCtrl::mdiTile($this->docks->hwndMdiClient, false);
                $this->forceRepaintAll();
                break;
            case CvbIdeMenuBuilder::CMD_TILE_H:
                AvisWinCtrl::mdiTile($this->docks->hwndMdiClient, true);
                $this->forceRepaintAll();
                break;
            case CvbIdeMenuBuilder::CMD_CASCADE:
                AvisWinCtrl::mdiCascade($this->docks->hwndMdiClient);
                $this->forceRepaintAll();
                break;

            case CvbIdeMenuBuilder::BTN_ADD_FILE:
                $newName = trim(AvisWinCtrl::getText($this->docks->hwndNewFile, 256));
                if ($newName === '') {
                    $prompted = AvisDialog::inputBox(
                        $this->hwndFrame,
                        'New CVBPHP Module',
                        'Enter new file name (.avis or .php):',
                        'Module1.avis'
                    );
                    if ($prompted === null) {
                        break;
                    }
                    $newName = trim($prompted);
                }
                $created = $this->explorer->addNewFile($newName);
                if ($created !== '') {
                    $this->activeFile = $created;
                    AvisRich::setText($this->children->hwndRichCode, AvisFio::readText($created));
                    AvisWinCtrl::setText($this->children->mdiCodeEditor, basename($created) . ' [Code]');
                    AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiCodeEditor);
                }
                break;

            case CvbIdeMenuBuilder::BTN_REM_FILE:
                $removed = $this->explorer->removeSelectedBuildFile();
                if ($removed !== '' && $this->activeFile === $removed) {
                    $this->activeFile = '';
                    AvisRich::setText($this->children->hwndRichCode, $this->codeBuffer);
                    AvisWinCtrl::setText($this->children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                }
                break;

            case CvbIdeMenuBuilder::CMD_REFRESH_TREE:
                $this->explorer->refresh();
                break;

            case CvbIdeDocks::TREE_FILES:
                if ($notify === 1 || $notify === 2) {
                    $file = $this->explorer->getSelectedFile();
                    if ($file !== '') {
                        $this->activeFile = $file;
                        AvisRich::setText($this->children->hwndRichCode, AvisFio::readText($file));
                        AvisWinCtrl::setText($this->children->mdiCodeEditor, basename($file) . ' [Code]');
                        AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiCodeEditor);
                    }
                }
                break;

            case CvbIdeDocks::LIST_CONTROLS:
                if ($notify === 1) {
                    $this->designer->selectIndex(AvisWinCtrl::getSelIndex($this->docks->hwndCtrlList));
                    $this->docks->syncPropertyValue($this->designer->getSelected());
                }
                break;

            case CvbIdeDocks::COMBO_PROP:
                if ($notify === 1) {
                    $this->docks->syncPropertyValue($this->designer->getSelected());
                }
                break;

            case CvbIdeDocks::BTN_APPLY_PROP:
                $prop = $this->docks->getSelectedPropertyName();
                $val  = AvisWinCtrl::getText($this->docks->hwndPropVal, 1024);
                $this->designer->updateProperty($prop, $val);
                $this->docks->refreshControls($this->designer->controls, $this->designer->getSelected());
                $this->forceRepaintAll();
                break;

            case CvbIdeMenuBuilder::CMD_EVENT_SUB:
                $sel = $this->designer->getSelected();
                if ($sel !== null) {
                    $this->activeFile = '';
                    $this->ensureEventStub($sel);
                    AvisWinCtrl::setText($this->children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                    AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiCodeEditor);
                }
                break;

            case CvbIdeMenuBuilder::CMD_CLEAR_FORM:
                $this->designer->clearAll();
                $this->docks->refreshControls($this->designer->controls, null);
                $this->forceRepaintAll();
                break;

            case CvbIdeMenuBuilder::CMD_SAVE:
                $text = AvisRich::getText($this->children->hwndRichCode, 65536);
                if ($this->activeFile !== '') {
                    AvisFio::writeText($this->activeFile, $text);
                    $this->children->appendLog("[SAVE] Wrote {$this->activeFile}\r\n");
                } else {
                    $this->codeBuffer = $text;
                    $outAvis = $this->buildsDir . '\\Form1.avis';
                    $this->designer->compileAvis($outAvis, $this->codeBuffer);
                    $this->explorer->refresh();
                    $this->children->appendLog("[BUILD] Compiled {$outAvis}\r\n");
                }
                break;

            case CvbIdeMenuBuilder::CMD_RUN:
                if ($this->activeFile === '') {
                    $this->codeBuffer = AvisRich::getText($this->children->hwndRichCode, 65536);
                }
                $outAvis = $this->buildsDir . '\\Form1.avis';
                $this->designer->compileAvis($outAvis, $this->codeBuffer);
                $this->explorer->refresh();
                $this->children->appendLog("[RUN] Launching {$outAvis}\r\n");
                AvisWin32::ShellExecuteA(0, 'open', $outAvis, '', $this->buildsDir, 1);
                break;

            case CvbIdeMdiChildren::BTN_SEND_DOS:
                $raw = trim(AvisWinCtrl::getText($this->children->hwndRichPrompt, 32768));
                if ($raw !== '') {
                    AvisWinCtrl::setText($this->children->hwndRichPrompt, '');
                    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
                    foreach ($lines as $line) {
                        $cmd = trim($line);
                        if ($cmd === '') {
                            continue;
                        }
                        $this->children->appendLog("> {$cmd}\r\n");
                        if (AvisConsole::isRunning()) {
                            AvisConsole::send($cmd);
                        } else {
                            $out = shell_exec('cmd.exe /c ' . $cmd . ' 2>&1');
                            if (is_string($out) && $out !== '') {
                                $this->children->appendLog($out . "\r\n");
                            }
                        }
                    }
                }
                break;

            case CvbIdeMenuBuilder::BTN_WS2_GET:
                AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiConsole);
                $this->children->appendLog("[WS2] Outbound HTTP GET -> example.com:80...\r\n");
                $resp  = AvisWs2::httpGet('example.com', '/', 80, 3500);
                $first = strtok($resp, "\r\n") ?: 'No response';
                $this->children->appendLog("[WS2] Response: {$first} (" . strlen($resp) . " bytes)\r\n");
                break;

            case CvbIdeMenuBuilder::CMD_WS2_IPIFY:
                AvisWinCtrl::mdiActivate($this->docks->hwndMdiClient, $this->children->mdiConsole);
                $this->children->appendLog("[WS2] Outbound HTTP GET -> api.ipify.org:80...\r\n");
                $resp = AvisWs2::httpGet('api.ipify.org', '/?format=json', 80, 3500);
                $body = ($resp !== '' && str_contains($resp, "\r\n\r\n")) ? trim(explode("\r\n\r\n", $resp, 2)[1]) : 'No response';
                $this->children->appendLog("[WS2] Public IP JSON: {$body}\r\n");
                break;

            case CvbIdeMenuBuilder::BTN_CLEAR_LOG:
                AvisWinCtrl::setText($this->children->hwndRichLog, '');
                break;

            case CvbIdeMenuBuilder::CMD_ABOUT:
                $details = implode("\r\n", [
                    'Runtime Architecture : Windows 11 x64 | MSVC | PHP 8.5 NTS x64 (Zero FFI)',
'Visual Workspace     : Dark-Mode MDI Frame + Child Windows (avis_winctrl.dll)',
'Native Menu Engine   : avis_menu.dll (Bar Handle: 0x' . dechex($this->hMenuBar) . ')',
'Code & Lexer Surface : Scintilla / Lexilla PHP + RichEdit (avis_rich.dll)',
'Embedded Browser     : WebView2 3-DLL Suite (avis_wv2.dll)',
'Live Console & Net   : Background DOS + Outbound Winsock2 (' . (AvisWs2::init() ? 'ONLINE' : 'OFFLINE') . ')',
'MDI Frame Handle     : 0x' . dechex($this->hwndFrame),
]);
AvisDialog::showAbout(
$this->hwndFrame,
'CVBPHP Studio IDE',
'Version 1.4',
'Visual Basic-Style Native Win32 IDE for AVIS',
$details
);
break;
case CvbIdeMenuBuilder::CMD_EXIT:
AvisWinCtrl::destroy($this->hwndFrame);
break;
}
}
}