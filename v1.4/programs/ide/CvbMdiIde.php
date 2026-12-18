<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Dark-Mode MDI Visual Studio / Visual Basic IDE for AVIS
 * Uses: AvisWinCtrl (MDI Frame + Children), AvisRich, AvisTree, AvisWv2, AvisConsole, AvisWs2, AvisTracker
 * Location: programs\ide\CvbMdiIde.php
 */
final class CvbMdiIde
{
    // Top Toolbar Command IDs
    private const ID_BTN_RUN          = 101;
    private const ID_BTN_SAVE         = 102;
    private const ID_BTN_EVENT_SUB    = 103;
    private const ID_BTN_CLEAR_FORM   = 104;
    private const ID_BTN_TILE_H       = 105;
    private const ID_BTN_TILE_V       = 106;
    private const ID_BTN_CASCADE      = 107;
    private const ID_BTN_WEB_PREVIEW  = 108;

    // Left Toolbox IDs
    private const ID_TB_BUTTON        = 201;
    private const ID_TB_TEXTBOX       = 202;
    private const ID_TB_LABEL         = 203;
    private const ID_TB_LISTBOX       = 204;
    private const ID_TB_COMBOBOX      = 205;
    private const ID_TB_CHECKBOX      = 206;

    // Left Project Explorer IDs
    private const ID_EDIT_NEW_FILE    = 240;
    private const ID_BTN_ADD_FILE     = 241;
    private const ID_BTN_REM_FILE     = 242;
    private const ID_TREE_FILES       = 243;

    // MDI Child Code & Console IDs
    private const ID_RICH_CODE        = 310;
    private const ID_RICH_LOG         = 320;
    private const ID_RICH_PROMPT      = 321;
    private const ID_BTN_SEND_DOS     = 322;
    private const ID_BTN_CLEAR_LOG    = 323;
    private const ID_BTN_WS2_GET      = 324;

    // Right Dock: Controls & Properties
    private const ID_LIST_CONTROLS    = 401;
    private const ID_COMBO_PROP       = 402;
    private const ID_EDIT_PROP_VAL    = 403;
    private const ID_BTN_APPLY_PROP   = 404;

    private string $rootDir;
    private string $buildsDir;
    private CvbFormDesigner $designer;
    private CvbProjectExplorer $explorer;

    // Main MDI Frame & Client
    private int $hwndFrame     = 0;
    private int $hwndMdiClient = 0;

    // Docked Side Controls
    private int $hwndNewFile   = 0;
    private int $hwndTree      = 0;
    private int $hwndCtrlList  = 0;
    private int $hwndPropCombo = 0;
    private int $hwndPropVal   = 0;
    private int $hwndStatus    = 0;

    // MDI Child Windows
    private int $mdiFormDesign = 0;
    private int $mdiCodeEditor = 0;
    private int $mdiConsole    = 0;
    private int $mdiWebView    = 0;

    // Controls inside MDI Children
    private int $hwndRichCode   = 0;
    private int $hwndRichLog    = 0;
    private int $hwndRichPrompt = 0;
    private int $hWv2View       = 0;

    private string $codeBuffer = '';
    private string $activeFile = '';

    public function __construct(string $rootDir)
    {
        $this->rootDir   = rtrim($rootDir, "\\/");
        $this->buildsDir = $this->rootDir . '\\programs\\builds';
        AvisRoot::ensureDir($this->buildsDir);

        $this->designer = new CvbFormDesigner();
        $this->explorer = new CvbProjectExplorer($this->rootDir);

        $this->codeBuffer = <<<'PHP'
public function Form_Load(): void
{
    // Runs automatically when Form1 opens
    AvisWinCtrl::setText($this->controls['txtText1'], 'CVBPHP v1.4 Dark MDI Ready');
}
PHP;
    }

    public function run(): void
    {
        $this->hwndFrame = AvisWinCtrl::createMdiFrame(
            'CVBPHP v1.4 — Dark Studio IDE (MDI + Scintilla + WebView2 + DOS/WS2)',
            20,
            15,
            1480,
            900,
            0,
            true
        );

        if ($this->hwndFrame === 0) {
            AvisBox::show('IDE Boot Error', 'AvisWinCtrl::createMdiFrame returned 0.');
            return;
        }
        AvisTracker::bind('CVB_MDI_FRAME', $this->hwndFrame);

        $this->buildDocksAndMdiClient();
        $this->spawnMdiChildren();
        $this->explorer->attachTree($this->hwndTree);

        AvisConsole::start($this->rootDir, 0);
        AvisConsole::attach($this->hwndFrame, 1);
        AvisWs2::init();

        $pid = AvisConsole::getPid();
        $this->appendLog("=== CVBPHP v1.4 Dark Studio Online | DOS PID: {$pid} | Outbound WS2 Ready ===\r\n");

        $this->placeControl('TextBox', 'Hello CVBPHP!');
        $this->placeControl('CommandButton', 'Run Action');
        AvisWinCtrl::mdiTile($this->hwndMdiClient, false);

        AvisWinCtrl::show($this->hwndFrame, 5);
        $this->forceRepaintAll();

        while ((int) AvisWin32::IsWindow($this->hwndFrame) !== 0) {
            if (AvisWinCtrl::pumpMessages($this->hwndMdiClient, 64) < 0) {
                break;
            }

            foreach ([$this->hwndFrame, $this->mdiFormDesign, $this->mdiCodeEditor, $this->mdiConsole] as $targetHwnd) {
                if ($targetHwnd === 0) {
                    continue;
                }
                while (($cmd = AvisWinCtrl::popCommand($targetHwnd)) !== null) {
                    $this->handleCommand($cmd['ctrlId'], $cmd['notifyCode']);
                }
            }

            $dosOut = AvisConsole::readOutput(16384);
            if ($dosOut !== '') {
                $this->appendLog($dosOut);
            }

            if ($this->hWv2View !== 0) {
                AvisWv2::pumpEvents(8);
            }

            AvisWin32::Sleep(10);
        }
    }

    private function buildDocksAndMdiClient(): void
    {
        // Top Toolbar
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_RUN, '▶ Run (F5)', 10, 6, 100, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_SAVE, 'Save', 116, 6, 75, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_EVENT_SUB, '+ Event Sub', 197, 6, 100, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_CLEAR_FORM, 'Clear Form', 303, 6, 92, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_TILE_V, 'Tile Vertical', 405, 6, 98, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_TILE_H, 'Tile Horiz', 509, 6, 90, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_CASCADE, 'Cascade', 605, 6, 80, 28);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_WEB_PREVIEW, 'WebView2 Preview', 691, 6, 130, 28);

        // Left Dock: Toolbox + Project Explorer
        AvisWinCtrl::createControl($this->hwndFrame, 'STATIC', 0, 'VB6 TOOLBOX', 10, 42, 220, 18);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_BUTTON, 'CommandButton', 10, 62, 107, 26);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_TEXTBOX, 'TextBox', 123, 62, 107, 26);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_LABEL, 'Label', 10, 92, 107, 26);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_LISTBOX, 'ListBox', 123, 92, 107, 26);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_COMBOBOX, 'ComboBox', 10, 122, 107, 26);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_TB_CHECKBOX, 'CheckBox', 123, 122, 107, 26);

        AvisWinCtrl::createControl($this->hwndFrame, 'STATIC', 0, 'PROJECT EXPLORER', 10, 158, 220, 18);
        $this->hwndNewFile = AvisWinCtrl::createControl($this->hwndFrame, 'EDIT', self::ID_EDIT_NEW_FILE, 'Module1.avis', 10, 178, 220, 24, 0x0080);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_ADD_FILE, '+ Add File', 10, 206, 107, 25);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_REM_FILE, '- Remove File', 123, 206, 107, 25);
        $this->hwndTree = AvisTree::create($this->hwndFrame, self::ID_TREE_FILES, 10, 236, 220, 595);

        // Center MDI Client Workspace
        $this->hwndMdiClient = AvisWinCtrl::createMdiClient($this->hwndFrame, 0, 5000, 240, 42, 880, 789);
        AvisTracker::bind('CVB_MDI_CLIENT', $this->hwndMdiClient);

        // Right Dock: Form Controls + Property Inspector
        AvisWinCtrl::createControl($this->hwndFrame, 'STATIC', 0, 'DESIGNER CONTROLS', 1130, 42, 325, 18);
        $this->hwndCtrlList = AvisWinCtrl::createControl($this->hwndFrame, 'LISTBOX', self::ID_LIST_CONTROLS, '', 1130, 62, 325, 290, 0x00200001);

        AvisWinCtrl::createControl($this->hwndFrame, 'STATIC', 0, 'PROPERTY INSPECTOR', 1130, 364, 325, 18);
        $this->hwndPropCombo = AvisWinCtrl::createControl($this->hwndFrame, 'COMBOBOX', self::ID_COMBO_PROP, '', 1130, 386, 325, 180, 0x00200003);
        foreach (['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'] as $prop) {
            AvisWinCtrl::addItem($this->hwndPropCombo, $prop);
        }
        AvisWinCtrl::setSelIndex($this->hwndPropCombo, 1);

        $this->hwndPropVal = AvisWinCtrl::createControl($this->hwndFrame, 'EDIT', self::ID_EDIT_PROP_VAL, '', 1130, 418, 235, 26, 0x0080);
        AvisWinCtrl::createControl($this->hwndFrame, 'BUTTON', self::ID_BTN_APPLY_PROP, 'Apply', 1372, 418, 83, 26);

        // Bottom Status Strip
        $this->hwndStatus = AvisWinCtrl::createControl($this->hwndFrame, 'STATIC', 0, 'CVBPHP v1.4 Dark Studio Ready', 10, 836, 1445, 20);
    }

    private function spawnMdiChildren(): void
    {
        // MDI Child 1: Visual Form1 Designer
        $this->mdiFormDesign = AvisWinCtrl::createMdiChild($this->hwndMdiClient, 'Form1.cvbphp [Design]', 10, 10, 430, 390, true);
        AvisTracker::bind('MDI_FORM_DESIGN', $this->mdiFormDesign);

        // MDI Child 2: Scintilla / RichEdit Code Editor
        $this->mdiCodeEditor = AvisWinCtrl::createMdiChild($this->hwndMdiClient, 'Form1.cvbphp [Code]', 450, 10, 420, 390, true);
        $this->hwndRichCode  = AvisRich::create($this->mdiCodeEditor, self::ID_RICH_CODE, 6, 6, 396, 340, false, 'php');
        AvisRich::setText($this->hwndRichCode, $this->codeBuffer);
        AvisTracker::bind('MDI_CODE_EDITOR', $this->mdiCodeEditor);

        // MDI Child 3: Real-Time DOS Console + Multi-Line LLM/Command Prompt
$this->mdiConsole = AvisWinCtrl::createMdiChild($this->hwndMdiClient, 'Console [DOS + Outbound WS2]', 10, 410, 860, 365, true);
$this->hwndRichLog = AvisWinCtrl::createControl(
$this->mdiConsole,
'EDIT',
self::ID_RICH_LOG,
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
self::ID_RICH_PROMPT,
'',
8,
179,
830,
78,
0x00200044 | 0x00100000
);
AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::ID_BTN_SEND_DOS, 'Send DOS / Batch', 8, 263, 175, 28);
AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::ID_BTN_WS2_GET, 'WS2 HTTP GET Test', 191, 263, 165, 28);
AvisWinCtrl::createControl($this->mdiConsole, 'BUTTON', self::ID_BTN_CLEAR_LOG, 'Clear Console', 364, 263, 130, 28);
AvisTracker::bind('MDI_CONSOLE', $this->mdiConsole);
}
private function openWebViewPreview(): void
{
if ($this->mdiWebView !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0) {
AvisWinCtrl::mdiActivate($this->hwndMdiClient, $this->mdiWebView);
return;
}
$this->mdiWebView = AvisWinCtrl::createMdiChild($this->hwndMdiClient, 'WebView2 Live HTML Preview', 80, 60, 640, 460, true);
if ($this->mdiWebView === 0) {
return;
}
AvisWv2::initHeadless($this->buildsDir . '\wv2_profile');
$this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 4, 620, 415);
if ($this->hWv2View !== 0) {
AvisWv2::showHead($this->hWv2View, true);
$html = <<<'HTML'



CVBPHP v1.4 — Live WebView2 Head
Powered by avis_wv2.dll + avis_wv2_head.dll + avis_wv2_headless.dll.
Send WebMessage to PHP



HTML;
AvisWv2::setHtml($this->hWv2View, $html, true);
}
}
private function placeControl(string $vbType, string $caption = ''): void
{
$ctrl = $this->designer->addControl($this->mdiFormDesign, $vbType, $caption);
$this->ensureEventStub($ctrl);
$this->refreshControlsList();
$this->forceRepaintAll();
}
private function ensureEventStub(array $control): void
{
$name   = (string) $control['name'];
$vbType = (string) $control['vbType'];
$method = ($vbType === 'CommandButton') ? ($name . '_Click') : ($name . '_Change');
if ($this->activeFile === '') {
$this->codeBuffer = AvisRich::getText($this->hwndRichCode, 65536);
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
AvisRich::setText($this->hwndRichCode, $this->codeBuffer);
}
}
private function refreshControlsList(): void
{
AvisWinCtrl::clearItems($this->hwndCtrlList);
foreach ($this->designer->controls as $c) {
AvisWinCtrl::addItem(
$this->hwndCtrlList,
sprintf('%s (%s) [%d,%d %dx%d]', $c['name'], $c['vbType'], $c['x'], $c['y'], $c['w'], $c['h'])
);
}
$sel = $this->designer->getSelected();
if ($sel !== null) {
AvisWinCtrl::setText($this->hwndPropVal, (string) $sel['caption']);
}
}
private function appendLog(string $text): void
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
private function forceRepaintAll(): void
{
foreach ([$this->hwndFrame, $this->hwndMdiClient, $this->mdiFormDesign, $this->mdiCodeEditor, $this->mdiConsole, $this->hwndTree] as $h) {
if ($h !== 0) {
AvisWin32::InvalidateRect($h, 0, 1);
AvisWin32::UpdateWindow($h);
}
}
}
private function handleCommand(int $ctrlId, int $notify): void
{
switch ($ctrlId) {
case self::ID_TB_BUTTON:
$this->placeControl('CommandButton');
break;
case self::ID_TB_TEXTBOX:
$this->placeControl('TextBox');
break;
case self::ID_TB_LABEL:
$this->placeControl('Label');
break;
case self::ID_TB_LISTBOX:
$this->placeControl('ListBox');
break;
case self::ID_TB_COMBOBOX:
$this->placeControl('ComboBox');
break;
case self::ID_TB_CHECKBOX:
$this->placeControl('CheckBox');
break;
case self::ID_BTN_TILE_V:
AvisWinCtrl::mdiTile($this->hwndMdiClient, false);
$this->forceRepaintAll();
break;
case self::ID_BTN_TILE_H:
AvisWinCtrl::mdiTile($this->hwndMdiClient, true);
$this->forceRepaintAll();
break;
case self::ID_BTN_CASCADE:
AvisWinCtrl::mdiCascade($this->hwndMdiClient);
$this->forceRepaintAll();
break;
case self::ID_BTN_WEB_PREVIEW:
$this->openWebViewPreview();
break;
case self::ID_BTN_ADD_FILE:
$newName = AvisWinCtrl::getText($this->hwndNewFile, 256);
$created = $this->explorer->addNewFile($newName);
if ($created !== '') {
$this->activeFile = $created;
AvisRich::setText($this->hwndRichCode, AvisFio::readText($created));
AvisWinCtrl::setText($this->mdiCodeEditor, basename($created) . ' [Code]');
AvisWinCtrl::mdiActivate($this->hwndMdiClient, $this->mdiCodeEditor);
}
break;
case self::ID_BTN_REM_FILE:
$removed = $this->explorer->removeSelectedBuildFile();
if ($removed !== '' && $this->activeFile === $removed) {
$this->activeFile = '';
AvisRich::setText($this->hwndRichCode, $this->codeBuffer);
AvisWinCtrl::setText($this->mdiCodeEditor, 'Form1.cvbphp [Code]');
}
break;
case self::ID_TREE_FILES:
if ($notify === 1 || $notify === 2) {
$file = $this->explorer->getSelectedFile();
if ($file !== '') {
$this->activeFile = $file;
AvisRich::setText($this->hwndRichCode, AvisFio::readText($file));
AvisWinCtrl::setText($this->mdiCodeEditor, basename($file) . ' [Code]');
AvisWinCtrl::mdiActivate($this->hwndMdiClient, $this->mdiCodeEditor);
}
}
break;
case self::ID_LIST_CONTROLS:
if ($notify === 1) {
$this->designer->selectIndex(AvisWinCtrl::getSelIndex($this->hwndCtrlList));
$sel = $this->designer->getSelected();
if ($sel !== null) {
AvisWinCtrl::setText($this->hwndPropVal, (string) $sel['caption']);
}
}
break;
case self::ID_BTN_APPLY_PROP:
$props = ['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'];
$prop  = $props[AvisWinCtrl::getSelIndex($this->hwndPropCombo)] ?? 'Caption';
$val   = AvisWinCtrl::getText($this->hwndPropVal, 1024);
$this->designer->updateProperty($prop, $val);
$this->refreshControlsList();
$this->forceRepaintAll();
break;
case self::ID_BTN_EVENT_SUB:
$sel = $this->designer->getSelected();
if ($sel !== null) {
$this->activeFile = '';
$this->ensureEventStub($sel);
AvisWinCtrl::setText($this->mdiCodeEditor, 'Form1.cvbphp [Code]');
AvisWinCtrl::mdiActivate($this->hwndMdiClient, $this->mdiCodeEditor);
}
break;
case self::ID_BTN_CLEAR_FORM:
$this->designer->clearAll();
$this->refreshControlsList();
$this->forceRepaintAll();
break;
case self::ID_BTN_SAVE:
$text = AvisRich::getText($this->hwndRichCode, 65536);
if ($this->activeFile !== '') {
AvisFio::writeText($this->codeConsoleActiveOrFile(), $text);
$this->appendLog("[SAVE] Wrote {$this->activeFile}\r\n");
} else {
$this->codeBuffer = $text;
$outAvis = $this->buildsDir . '\Form1.avis';
$this->designer->compileAvis($outAvis, $this->codeBuffer);
$this->explorer->refresh();
$this->appendLog("[BUILD] Compiled {$outAvis}\r\n");
}
break;
case self::ID_BTN_RUN:
if ($this->activeFile === '') {
$this->codeBuffer = AvisRich::getText($this->hwndRichCode, 65536);
}
$outAvis = $this->buildsDir . '\Form1.avis';
$this->designer->compileAvis($outAvis, $this->codeBuffer);
$this->explorer->refresh();
$this->appendLog("[RUN] Launching {$outAvis}\r\n");
AvisWin32::ShellExecuteA(0, 'open', $outAvis, '', $this->buildsDir, 1);
break;
case self::ID_BTN_SEND_DOS:
$raw = trim(AvisWinCtrl::getText($this->hwndRichPrompt, 32768));
if ($raw !== '') {
AvisWinCtrl::setText($this->hwndRichPrompt, '');
$lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
foreach ($lines as $line) {
$cmd = trim($line);
if ($cmd === '') {
continue;
}
$this->appendLog("> {$cmd}\r\n");
if (AvisConsole::isRunning()) {
AvisConsole::send($cmd);
} else {
$out = shell_exec('cmd.exe /c ' . $cmd . ' 2>&1');
if (is_string($out) && $out !== '') {
$this->appendLog($out . "\r\n");
}
}
}
}
break;
case self::ID_BTN_WS2_GET:
$this->appendLog("[WS2] Outbound HTTP GET -> example.com:80...\r\n");
$resp  = AvisWs2::httpGet('example.com', '/', 80, 2500);
$first = strtok($resp, "\r\n") ?: 'No response';
$this->appendLog("[WS2] Response: {$first}\r\n");
break;
case self::ID_BTN_CLEAR_LOG:
AvisWinCtrl::setText($this->hwndRichLog, '');
break;
}
}
private function codeConsoleActiveOrFile(): string
{
return $this->activeFile;
}
}