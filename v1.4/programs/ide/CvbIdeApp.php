<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Visual Basic-Style Tabbed GUI IDE Workspace
 * Location: programs\ide\CvbIdeApp.php
 */
final class CvbIdeApp
{
    private const IDE_TITLE = 'CVBPHP v1.4 — Visual Basic IDE for AVIS (Tabbed Rich + File Tree)';

    // Toolbar Command IDs
    private const ID_BTN_RUN         = 101;
    private const ID_BTN_SAVE        = 102;
    private const ID_BTN_LOAD        = 103;
    private const ID_BTN_EVENT_STUB  = 104;
    private const ID_BTN_CLEAR_FORM  = 105;
    private const ID_BTN_MATRIX_INFO = 106;
    private const ID_BTN_REFRESH_TREE= 107;

    // Toolbox Control IDs
    private const ID_TB_BUTTON       = 201;
    private const ID_TB_TEXTBOX      = 202;
    private const ID_TB_LABEL        = 203;
    private const ID_TB_LISTBOX      = 204;
    private const ID_TB_COMBOBOX     = 205;
    private const ID_TB_RICHTEXT     = 206;

    // Left File Tree ID
    private const ID_TREE_FILES      = 250;

    // Center Tab Bar & Tab-Switch Buttons
    private const ID_CENTER_TAB      = 300;
    private const ID_TAB_BTN_DESIGN  = 301;
    private const ID_TAB_BTN_CODE    = 302;
    private const ID_TAB_BTN_CONSOLE = 303;

    // Center Tab Views
    private const ID_RICH_CODE       = 310;
    private const ID_RICH_BUS_LOG    = 320;
    private const ID_RICH_DOS_PROMPT = 321;
    private const ID_BTN_DOS_SEND    = 322;
    private const ID_BTN_DOS_CLEAR   = 323;

    // Right Dock: Controls & Property Inspector
    private const ID_LIST_CONTROLS   = 401;
    private const ID_COMBO_PROP      = 402;
    private const ID_EDIT_PROP_VAL   = 403;
    private const ID_BTN_APPLY_PROP  = 404;

    private AvisDllMatrix $matrix;
    private AvisUiEngine $ui;
    private AvisRealtimeBus $bus;
    private AvisProjectSerializer $serializer;
    private CvbFormDesigner $designer;
    private CvbCodeEditor $editor;
    private CvbProjectTree $projectTree;

    private int $hwndIde       = 0;
    private int $hwndTree      = 0;
    private int $hwndCenterTab = 0;
    private int $activeTab     = 0; // 0 = Form Designer, 1 = Code Editor, 2 = Console

    // Tab 0: Form Designer
    private int $hwndCanvas    = 0;

    // Tab 1: Rich Code Editor
    private int $hwndCode      = 0;
    private string $openedFile = '';

    // Tab 2: Rich Console Output + Multi-Line LLM/DOS Prompt Area
    private int $hwndBusLog    = 0;
    private int $hwndDosPrompt = 0;
    private int $hwndBtnSend   = 0;
    private int $hwndBtnClear  = 0;

    // Right Dock
    private int $hwndCtrlList  = 0;
    private int $hwndPropCombo = 0;
    private int $hwndPropVal   = 0;

    private string $defaultProjFile;
    private string $defaultBuildAvis;

    public function __construct(
        AvisDllMatrix $matrix,
        AvisUiEngine $ui,
        AvisRealtimeBus $bus,
        AvisProjectSerializer $serializer
    ) {
        $this->matrix      = $matrix;
        $this->ui          = $ui;
        $this->bus         = $bus;
        $this->serializer  = $serializer;
        $this->designer    = new CvbFormDesigner($ui);
        $this->editor      = new CvbCodeEditor();
        $this->projectTree = new CvbProjectTree($matrix, $ui);

        $buildsDir = $this->matrix->rootDir . '\\programs\\builds';
        if (!is_dir($buildsDir)) {
            @mkdir($buildsDir, 0777, true);
        }
        $this->defaultProjFile  = $buildsDir . '\\Form1.cvbproj';
        $this->defaultBuildAvis = $buildsDir . '\\Form1.avis';
    }

    public function run(): void
    {
        $this->hwndIde = $this->ui->createWindow(0, 0, self::IDE_TITLE, 30, 20, 1380, 860);
        if ($this->hwndIde === 0) {
            return;
        }
        $this->ui->trackGuid('CVB_IDE_MAIN', $this->hwndIde);

        $this->buildWorkspace();
        $this->projectTree->populate($this->hwndTree);

        $busBootMsg = $this->bus->start($this->hwndIde);
        $this->appendBusLog("=== CVBPHP v1.4 Real-Time Console & Outbound Winsock2 Client ===\r\n" . $busBootMsg . "\r\n");

        // Seed starter controls
        $this->addToolboxControl('TextBox', 'Hello from CVBPHP!');
        $this->addToolboxControl('CommandButton', 'Run Action');

        // Start on Tab 0 (Form Designer)
        $this->switchCenterTab(0);
        $this->ui->show($this->hwndIde, 5);

        $lastTabPolled = 0;

        while ((int) $this->matrix->win32('IsWindow', $this->hwndIde) !== 0) {
            if ($this->ui->pumpMessages(0, 64) < 0) {
                break;
            }

            while (($cmd = $this->ui->popCommand($this->hwndIde)) !== null) {
                $this->handleCommand($cmd['ctrlId'], $cmd['notifyCode']);
            }

            // Sync if user clicked directly on the native SysTabControl32 / avis_tab header
            $nativeTabIdx = $this->ui->getActiveTab($this->hwndCenterTab);
            if ($nativeTabIdx >= 0 && $nativeTabIdx <= 2 && $nativeTabIdx !== $lastTabPolled) {
                $lastTabPolled = $nativeTabIdx;
                $this->switchCenterTab($nativeTabIdx);
            }

            // Poll live DOS stdout & outbound Winsock2 responses in real time
            $live = $this->bus->poll();
            if ($live['dos'] !== '') {
                $this->appendBusLog($live['dos']);
            }
            foreach ($live['ws2'] as $wsMsg) {
                $this->appendBusLog($wsMsg . "\r\n");
            }

            $this->matrix->win32('Sleep', 10);
        }
    }

    private function buildWorkspace(): void
    {
        // 1. Top Toolbar
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_RUN, '▶ Run (F5)', 12, 8, 105, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_SAVE, 'Save .cvbproj', 124, 8, 110, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_LOAD, 'Load .cvbproj', 241, 8, 110, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_EVENT_STUB, '+ Event Sub', 358, 8, 105, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_CLEAR_FORM, 'Clear Form', 470, 8, 95, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_REFRESH_TREE, 'Refresh Tree', 572, 8, 105, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_MATRIX_INFO, 'DLL Matrix', 684, 8, 100, 28);

        // 2. Left Dock Top: VB6 Toolbox
        $this->ui->createControl($this->hwndIde, 'STATIC', 0, 'TOOLBOX', 12, 44, 210, 20);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_BUTTON, 'CommandButton', 12, 66, 210, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_TEXTBOX, 'TextBox', 12, 98, 210, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_LABEL, 'Label', 12, 130, 210, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_LISTBOX, 'ListBox', 12, 162, 210, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_COMBOBOX, 'ComboBox', 12, 194, 210, 28);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TB_RICHTEXT, 'RichTextBox', 12, 226, 210, 28);

        // 3. Left Dock Bottom: Project & Redist File Tree (avis_tree.dll)
        $this->ui->createControl($this->hwndIde, 'STATIC', 0, 'PROJECT & EXT FILE TREE', 12, 264, 210, 20);
        $this->hwndTree = $this->ui->createFileTree($this->hwndIde, self::ID_TREE_FILES, 12, 286, 210, 520);

        // 4. Center Header: Tracker Tab Control (avis_tab.dll) + Quick Tab Switch Buttons
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TAB_BTN_DESIGN, '[1] Form Designer', 234, 44, 150, 26);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TAB_BTN_CODE, '[2] Code Editor (Rich)', 390, 44, 165, 26);
        $this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_TAB_BTN_CONSOLE, '[3] DOS & WS2 Console', 561, 44, 170, 26);

        $this->hwndCenterTab = $this->ui->createTabControl($this->hwndIde, self::ID_CENTER_TAB, 234, 74, 770, 28);
        $this->ui->addTab($this->hwndCenterTab, 0, 'Form1 [Design]');
        $this->ui->addTab($this->hwndCenterTab, 1, 'Form1.cvbphp [Code]');
        $this->ui->addTab($this->hwndCenterTab, 2, 'DOS & Outbound WS2 [Console]');

        // Center Workspace Area: x=234, y=106, w=770, h=700
        // Tab 0: Form Designer Canvas
        $this->hwndCanvas = $this->ui->createControl(
            $this->hwndIde,
            'STATIC',
            0,
            '',
            234,
            106,
            770,
            700,
            0x00800000 // WS_BORDER
        );

        // Tab 1: Scintilla / RichEdit Code Editor (avis_rich.dll)
        $this->hwndCode = $this->ui->createRichEditor(
            $this->hwndIde,
            self::ID_RICH_CODE,
            $this->editor->codeBuffer,
            234,
            106,
            770,
            700,
            false
        );

        // Tab 2: Rich Console Output Stream + Multi-Line LLM Prompt Box at Bottom
        $this->hwndBusLog = $this->ui->createRichEditor(
            $this->hwndIde,
            self::ID_RICH_BUS_LOG,
            '',
            234,
            106,
            770,
            520,
            true
        );

        $this->hwndDosPrompt = $this->ui->createRichEditor(
            $this->hwndIde,
            self::ID_RICH_DOS_PROMPT,
            '',
            234,
            634,
            770,
            132,
            false
        );

        $this->hwndBtnSend = $this->ui->createControl(
            $this->hwndIde,
            'BUTTON',
            self::ID_BTN_DOS_SEND,
            'Send Prompt / DOS Batch',
            234,
            772,
            210,
            32
        );

        $this->hwndBtnClear = $this->ui->createControl(
            $this->hwndIde,
            'BUTTON',
            self::ID_BTN_DOS_CLEAR,
            'Clear Console',
            454,
            772,
            130,
            32
        );

// 5. Right Dock: Form Controls & Property Inspector
$this->ui->createControl($this->hwndIde, 'STATIC', 0, 'FORM CONTROLS', 1016, 44, 340, 20);
$this->hwndCtrlList = $this->ui->createControl(
$this->hwndIde,
'LISTBOX',
self::ID_LIST_CONTROLS,
'',
1016,
66,
340,
260,
0x00200001
);
$this->ui->createControl($this->hwndIde, 'STATIC', 0, 'PROPERTY INSPECTOR', 1016, 338, 340, 20);
$this->hwndPropCombo = $this->ui->createControl(
$this->hwndIde,
'COMBOBOX',
self::ID_COMBO_PROP,
'',
1016,
362,
340,
180,
0x00200003
);
foreach (['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'] as $propName) {
$this->ui->addItem($this->hwndPropCombo, $propName);
}
$this->ui->setSelIndex($this->hwndPropCombo, 1);
$this->hwndPropVal = $this->ui->createControl(
$this->hwndIde,
'EDIT',
self::ID_EDIT_PROP_VAL,
'',
1016,
394,
240,
26,
0x0080
);
$this->ui->createControl($this->hwndIde, 'BUTTON', self::ID_BTN_APPLY_PROP, 'Apply', 1264, 394, 92, 26);
}
/**
* Switches the active center pane between Form Designer (0), Code Editor (1), and Console (2).
*/
private function switchCenterTab(int $tabIndex): void
{
$this->activeTab = $tabIndex;
$this->ui->setActiveTab($this->hwndCenterTab, $tabIndex);
$this->ui->trackGuid('IDE_ACTIVE_TAB_INDEX', $tabIndex + 1);
// SW_SHOW = 5, SW_HIDE = 0
$showDesign  = ($tabIndex === 0) ? 5 : 0;
$showCode    = ($tabIndex === 1) ? 5 : 0;
$showConsole = ($tabIndex === 2) ? 5 : 0;
$this->ui->show($this->hwndCanvas, $showDesign);
foreach ($this->designer->controls as $ctrl) {
if (($ctrl['previewHwnd'] ?? 0) !== 0) {
$this->ui->show((int) $ctrl['previewHwnd'], $showDesign);
}
}
$this->ui->show($this->hwndCode, $showCode);
$this->ui->show($this->hwndBusLog, $showConsole);
$this->ui->show($this->hwndDosPrompt, $showConsole);
$this->ui->show($this->hwndBtnSend, $showConsole);
$this->ui->show($this->hwndBtnClear, $showConsole);
}
private function addToolboxControl(string $vbType, string $caption = ''): void
{
$ctrl = $this->designer->addControl($this->hwndCanvas, $vbType, $caption);
$this->editor->ensureEventStub($ctrl);
$this->ui->setRichText($this->hwndCode, $this->editor->codeBuffer);
$this->refreshControlsList();
if ($this->activeTab !== 0) {
$this->switchCenterTab(0);
}
}
private function refreshControlsList(): void
{
$this->ui->clearItems($this->hwndCtrlList);
foreach ($this->designer->controls as $ctrl) {
$this->ui->addItem(
$this->hwndCtrlList,
sprintf('%s (%s) [%d,%d %dx%d]', $ctrl['name'], $ctrl['vbType'], $ctrl['x'], $ctrl['y'], $ctrl['w'], $ctrl['h'])
);
}
$sel = $this->designer->getSelected();
if ($sel !== null) {
$this->ui->setText($this->hwndPropVal, (string) $sel['caption']);
}
}
private function appendBusLog(string $text): void
{
$this->ui->appendRichText($this->hwndBusLog, $text);
}
private function handleCommand(int $ctrlId, int $notify): void
{
switch ($ctrlId) {
case self::ID_TAB_BTN_DESIGN:
$this->switchCenterTab(0);
break;
case self::ID_TAB_BTN_CODE:
$this->switchCenterTab(1);
break;
case self::ID_TAB_BTN_CONSOLE:
$this->switchCenterTab(2);
break;
case self::ID_TB_BUTTON:
$this->addToolboxControl('CommandButton');
break;
case self::ID_TB_TEXTBOX:
$this->addToolboxControl('TextBox');
break;
case self::ID_TB_LABEL:
$this->addToolboxControl('Label');
break;
case self::ID_TB_LISTBOX:
$this->addToolboxControl('ListBox');
break;
case self::ID_TB_COMBOBOX:
$this->addToolboxControl('ComboBox');
break;
case self::ID_TB_RICHTEXT:
$this->addToolboxControl('RichTextBox');
break;
case self::ID_TREE_FILES:
// Open file in Code Editor tab on double-click (2) or selection change (1)
if ($notify === 2 || $notify === 1) {
$filePath = $this->projectTree->resolveSelectedPath($this->hwndTree);
if ($filePath !== '' && is_file($filePath)) {
$this->openedFile = $filePath;
$contents = (string) file_get_contents($filePath);
$this->ui->setRichText($this->hwndCode, $contents);
$this->switchCenterTab(1);
}
}
break;
case self::ID_BTN_REFRESH_TREE:
$this->projectTree->populate($this->hwndTree);
break;
case self::ID_LIST_CONTROLS:
if ($notify === 1) {
$idx = $this->ui->getSelIndex($this->hwndCtrlList);
$this->designer->selectIndex($idx);
$this->syncSelectedPropValue();
}
break;
case self::ID_COMBO_PROP:
if ($notify === 1) {
$this->syncSelectedPropValue();
}
break;
case self::ID_BTN_APPLY_PROP:
$props   = ['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'];
$propIdx = $this->ui->getSelIndex($this->hwndPropCombo);
$prop    = $props[$propIdx] ?? 'Caption';
$val     = $this->ui->getText($this->hwndPropVal, 1024);
$this->designer->updateSelectedProperty($prop, $val);
$this->refreshControlsList();
break;
case self::ID_BTN_EVENT_STUB:
$sel = $this->designer->getSelected();
if ($sel !== null) {
$this->editor->codeBuffer = $this->ui->getRichText($this->hwndCode, 65536);
$this->editor->ensureEventStub($sel);
$this->ui->setRichText($this->hwndCode, $this->editor->codeBuffer);
$this->switchCenterTab(1);
}
break;
case self::ID_BTN_CLEAR_FORM:
$this->designer->clearAll();
$this->refreshControlsList();
$this->switchCenterTab(0);
break;
case self::ID_BTN_SAVE:
if ($this->openedFile !== '' && $this->activeTab === 1) {
file_put_contents($this->openedFile, $this->ui->getRichText($this->hwndCode, 65536));
$this->appendBusLog("[IDE] Saved file -> {$this->openedFile}\r\n");
} else {
$this->editor->codeBuffer = $this->ui->getRichText($this->hwndCode, 65536);
$this->serializer->saveProject(
$this->defaultProjFile,
$this->designer->formSpec,
$this->designer->controls,
$this->editor->codeBuffer
);
$this->appendBusLog("[IDE] Saved project -> {$this->defaultProjFile}\r\n");
}
$this->projectTree->populate($this->hwndTree);
break;
case self::ID_BTN_LOAD:
$loaded = $this->serializer->loadProject($this->defaultProjFile);
if ($loaded !== null) {
$this->openedFile = '';
$this->designer->clearAll();
$this->designer->formSpec = $loaded['form'] ?? $this->designer->formSpec;
$savedControls = is_array($loaded['controls'] ?? null) ? $loaded['controls'] : [];
foreach ($savedControls as $c) {
$this->designer->addControl(
$this->hwndCanvas,
(string) ($c['vbType'] ?? 'CommandButton'),
(string) ($c['caption'] ?? '')
);
}
$this->editor->codeBuffer = (string) ($loaded['code'] ?? '');
$this->ui->setRichText($this->hwndCode, $this->editor->codeBuffer);
$this->refreshControlsList();
$this->switchCenterTab(0);
$this->appendBusLog("[IDE] Loaded project <- {$this->defaultProjFile}\r\n");
}
break;
case self::ID_BTN_RUN:
$this->editor->codeBuffer = $this->ui->getRichText($this->hwndCode, 65536);
$builtPath = $this->serializer->buildRunnableAvis(
$this->defaultBuildAvis,
$this->designer->formSpec,
$this->designer->controls,
$this->editor->codeBuffer
);
$this->projectTree->populate($this->hwndTree);
$this->appendBusLog("[BUILD] Compiled -> {$builtPath}\r\n");
$buildsDir = dirname($builtPath);
$this->matrix->win32('ShellExecuteA', 0, 'open', $builtPath, '', $buildsDir, 1);
break;
case self::ID_BTN_DOS_SEND:
$promptText = trim($this->ui->getRichText($this->hwndDosPrompt, 16384));
if ($promptText !== '') {
$lines = preg_split('/\r\n|\r|\n/', $promptText) ?: [];
foreach ($lines as $line) {
$cmd = trim($line);
if ($cmd === '') {
continue;
}
$this->appendBusLog("> {$cmd}\r\n");
$this->bus->sendDosCommand($cmd);
}
$this->ui->setRichText($this->hwndDosPrompt, '');
}
break;
case self::ID_BTN_DOS_CLEAR:
$this->ui->setRichText($this->hwndBusLog, '');
break;
case self::ID_BTN_MATRIX_INFO:
$online = 0;
$lines  = [];
foreach ($this->matrix->getMatrixStatus() as $dll => $h) {
if ($h !== 0) {
$online++;
}
$lines[] = sprintf('%-22s : %s', $dll, $h !== 0 ? sprintf('0x%X', $h) : 'OFFLINE');
}
$this->appendBusLog(sprintf("[MATRIX] %d DLLs Online:\r\n%s\r\n", $online, implode("\r\n", $lines)));
$this->switchCenterTab(2);
break;
}
}
private function syncSelectedPropValue(): void
{
$sel = $this->designer->getSelected();
if ($sel === null) {
return;
}
$props   = ['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'];
$propIdx = $this->ui->getSelIndex($this->hwndPropCombo);
$prop    = $props[$propIdx] ?? 'Caption';
$val = match ($prop) {
'Name'    => (string) $sel['name'],
'Caption' => (string) $sel['caption'],
'Left'    => (string) $sel['x'],
'Top'     => (string) $sel['y'],
'Width'   => (string) $sel['w'],
'Height'  => (string) $sel['h'],
default   => '',
};
$this->ui->setText($this->hwndPropVal, $val);
}
}