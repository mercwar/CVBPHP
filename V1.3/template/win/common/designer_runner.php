<?php
require_once __DIR__ . '\designer\designer_state.php';
require_once __DIR__ . '\designer\designer_inspector.php';
require_once __DIR__ . '\designer\designer_canvas.php';
require_once __DIR__ . '\designer\designer_io.php';
require_once __DIR__ . '\designer\designer_codewin.php';

class AvisDesignerRunner {
    private AvisDesignerState $st;
    private AvisDesignerInspector $inspector;
    private AvisDesignerCanvas $canvas;
    private AvisDesignerIO $io;
    private AvisDesignerCodeWin $codeWin;
    private array $btnStates = [];
    private array $treeItemPaths = [];
    private int $lastMainTreeSel = 0;
    private int $lastWinW = 0;
    private int $lastWinH = 0;
    private string $lastSavedWinSig = '';

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->st        = new AvisDesignerState($win, $ctrls);
        $this->inspector = new AvisDesignerInspector($this->st);
        $this->canvas    = new AvisDesignerCanvas($this->st, $this->inspector);
        $this->io        = new AvisDesignerIO($this->st, $this->canvas);
        $this->codeWin   = new AvisDesignerCodeWin($this->st, $this->io);
    }

    public function init(array $step): void {
        $this->st->initLibs($step);
        $this->restoreSessionState();
        $this->codeWin->syncProjectFolder();
        $this->styleMainTree();
        $this->refreshMainTree();
        $this->layoutMainWindow(true);

        $trk = $this->st->trackFfi ? 'ONLINE' : 'OFFLINE';
        $fio = $this->st->fioFfi ? 'ONLINE' : 'OFFLINE';
        $reg = $this->st->regFfi ? 'ONLINE' : 'OFFLINE';
        $this->st->setStatus("VB Form Designer Ready | Tracker: {$trk} | FIO: {$fio} | Reg: {$reg}");
    }

    public function tick(): void {
        $this->layoutMainWindow(false);
        $this->trackWindowState();
        $this->pollMainTree();

        $toolbox = [
            'toolButton'   => ['class' => 'BUTTON',            'text' => 'Command1', 'w' => 110, 'h' => 30,  'style' => 0x50000000],
            'toolTextBox'  => ['class' => 'EDIT',              'text' => 'Text1',    'w' => 150, 'h' => 26,  'style' => 0x50800080],
            'toolLabel'    => ['class' => 'STATIC',            'text' => 'Label1',   'w' => 120, 'h' => 22,  'style' => 0x50000100],
            'toolCheckBox' => ['class' => 'BUTTON',            'text' => 'Check1',   'w' => 120, 'h' => 24,  'style' => 0x50000003],
            'toolComboBox' => ['class' => 'COMBOBOX',          'text' => '',         'w' => 150, 'h' => 140, 'style' => 0x50200003],
            'toolListBox'  => ['class' => 'LISTBOX',           'text' => '',         'w' => 150, 'h' => 90,  'style' => 0x50A00001],
            'toolProgress' => ['class' => 'msctls_progress32', 'text' => '',         'w' => 180, 'h' => 22,  'style' => 0x50000001],
        ];

        foreach ($toolbox as $btnKey => $tpl) {
            if ($this->isButtonClicked($btnKey)) {
                $offset = (count($this->st->controlIds) % 8) * 18;
                $this->canvas->spawnControl(
                    $tpl['class'],
                    $tpl['text'],
                    $this->st->canvasX + 24 + $offset,
                    $this->st->canvasY + 24 + $offset,
                    $tpl['w'],
                    $tpl['h'],
                    $tpl['style']
                );
            }
        }

        if ($this->isButtonClicked('btnApplyProps')) {
            $this->inspector->applyProperties();
        }
        if ($this->isButtonClicked('btnDeleteCtrl')) {
            $this->canvas->deleteSelected();
        }
        if ($this->isButtonClicked('btnCreateMod')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $modPath = $this->io->createMod();
            $this->refreshMainTree();
            if ($modPath !== '') {
                $this->codeWin->openFile($modPath);
            }
        }
        if ($this->isButtonClicked('btnSaveForm')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->saveDesign();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnLoadForm')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->loadDesign();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnViewCode')) {
            $rec = $this->st->selectedId > 0 ? $this->st->getRecord($this->st->selectedId) : null;
            $this->codeWin->openForControl($rec);
            $this->st->regSet('LastProject', $this->st->formName);
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnExportRc')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->exportRunnableApp();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnRunApp')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $avisFile = $this->st->projectDir . '\\' . $this->st->formName . '.avis';
            if (!file_exists($avisFile)) {
                $this->io->exportRunnableApp();
                $this->refreshMainTree();
            }
            $escFile = str_replace(['\\', '"'], ['\\\\', '\"'], $avisFile);
            $this->st->win->ffi->CbordExec('ShellExecuteA(0, "open", "' . $escFile . '", "", "", 1)');
            $this->st->setStatus("Launched {$avisFile}");
        }

        $this->canvas->pollMouse(function(array $rec) {
            $this->codeWin->openForControl($rec);
        });

        $this->codeWin->tick();
    }

    public function cleanup(): void {
        $this->st->regSet('LastProject', $this->st->formName);
        $this->st->shutdown();
    }

    private function restoreSessionState(): void {
        $lastProj = $this->st->regGet('LastProject', '');
        if ($lastProj !== '') {
            $this->st->setCtrlText('txtProjectDir', $lastProj);
        }

        $hwnd = $this->st->win->hwnd;
        if ($hwnd > 0) {
            $ffi       = $this->st->win->ffi;
            $savedRect = $this->st->regGet('MainWinRect', '');
            $isMax     = $this->st->regGet('MainWinMax', '1');

            if ($savedRect !== '') {
                $parts = array_map('intval', explode(',', $savedRect));
                if (count($parts) === 4 && $parts[2] > 300 && $parts[3] > 200) {
                    $ffi->CbordExec("SetWindowPos($hwnd, 0, {$parts[0]}, {$parts[1]}, {$parts[2]}, {$parts[3]}, 4)");
                }
            }
            $ffi->CbordExec('ShowWindow(' . $hwnd . ', ' . ($isMax === '1' ? 3 : 1) . ')');
        }

        $this->codeWin->syncProjectFolder();
        $designFile = $this->st->projectDir . '\\' . $this->st->formName . '.design.json';
        if (file_exists($designFile)) {
            $this->io->loadDesign();
        }
    }

    private function trackWindowState(): void {
        $hwnd = $this->st->win->hwnd;
        if ($hwnd <= 0 || $this->st->regFfi === null) return;
        $ffi = $this->st->win->ffi;

        $isMax = ((int)$ffi->CbordExec("IsZoomed($hwnd)") !== 0) ? '1' : '0';

        $rc    = $ffi->new('int32_t[4]');
        $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $ffi->CbordExec("GetWindowRect($hwnd, $rcPtr)");
        $x = (int)$rc[0];
        $y = (int)$rc[1];
        $w = (int)($rc[2] - $rc[0]);
        $h = (int)($rc[3] - $rc[1]);

        if ($w < 300 || $h < 200) return;

        $sig = "{$isMax}|{$x},{$y},{$w},{$h}";
        if ($sig === $this->lastSavedWinSig) return;
        $this->lastSavedWinSig = $sig;

        $this->st->regSet('MainWinMax', $isMax);
        if ($isMax === '0') {
            $this->st->regSet('MainWinRect', "{$x},{$y},{$w},{$h}");
        }
    }

    private function styleMainTree(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4381, 0, 1577236)');
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4382, 0, 11132920)');
    }

    private function refreshMainTree(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;

        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4353, 0, -65536)');
        $this->treeItemPaths   = [];
        $this->lastMainTreeSel = 0;

        $dir         = rtrim($this->st->projectDir, '\\/');
        $projectsDir = dirname($dir);

        // 1. TOP ROOT NODE: Browse all projects in ...\designer\projects
        $hProjectsRoot = $this->insertMainTreeNode($hTree, 0, 'Projects', '');
        if (is_dir($projectsDir)) {
            $projFolders = scandir($projectsDir) ?: [];
            sort($projFolders);
            foreach ($projFolders as $folder) {
                if ($folder === '.' || $folder === '..') continue;
                if (!is_dir($projectsDir . '\\' . $folder)) continue;

                $label = (strcasecmp($folder, $this->st->formName) === 0)
                    ? "{$folder} *"
                    : $folder;
                $this->insertMainTreeNode($hTree, $hProjectsRoot, $label, 'PROJECT:' . $folder);
            }
        }
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hProjectsRoot . ')');

        // 2. SECOND ROOT NODE: Active project files & mods
        $hRootNode = $this->insertMainTreeNode($hTree, 0, $this->st->formName, '');

        $topFiles = glob($dir . '\\*.*') ?: [];
        sort($topFiles);
        foreach ($topFiles as $f) {
            if (!is_file($f)) continue;
            $real = realpath($f) ?: $f;
            $this->insertMainTreeNode($hTree, $hRootNode, basename($real), $real);
}
$modsDir = $dir . '\mods';
if (is_dir($modsDir)) {
$hModsNode = $this->insertMainTreeNode($hTree, $hRootNode, 'mods', '');
$modFiles  = glob($modsDir . '\*.php') ?: [];
sort($modFiles);
foreach ($modFiles as $mf) {
if (!is_file($mf)) continue;
$real = realpath($mf) ?: $mf;
$this->insertMainTreeNode($hTree, $hModsNode, basename($real), $real);
}
$ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hModsNode . ')');
}
$ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hRootNode . ')');
}
    private function insertMainTreeNode(int $hTree, int $hParent, string $label, string $fullPath): int {
        $ffi  = $this->st->win->ffi;
        $text = $label . "\0";
        $tBuf = $ffi->new('char[' . strlen($text) . ']');
        FFI::memcpy($tBuf, $text, strlen($text));
        $tPtr = (int)$ffi->cast('intptr_t', FFI::addr($tBuf))->cdata;

        $tvis    = $ffi->new('uint8_t[96]');
        $tvisPtr = (int)$ffi->cast('intptr_t', FFI::addr($tvis))->cdata;
        $ffi->cast('intptr_t*', FFI::addr($tvis[0]))[0]  = ($hParent === 0) ? -65536 : $hParent;
        $ffi->cast('intptr_t*', FFI::addr($tvis[8]))[0]  = -65534;
        $ffi->cast('uint32_t*', FFI::addr($tvis[16]))[0] = 0x0001;
        $ffi->cast('intptr_t*', FFI::addr($tvis[40]))[0] = $tPtr;

        $hItem = (int)$ffi->CbordExec('SendMessageA(' . $hTree . ', 4352, 0, ' . $tvisPtr . ')');
        if ($hItem > 0 && $fullPath !== '') {
            $this->treeItemPaths[$hItem] = $fullPath;
        }
        return $hItem;
    }

private function pollMainTree(): void {
$hTree = $this->st->ctrls->get('projectTree');
if ($hTree <= 0) return;
$ffi = $this->st->win->ffi;
$sel = (int)$ffi->CbordExec('SendMessageA(' . $hTree . ', 4362, 9, 0)');
if ($sel > 0 && $sel !== $this->lastMainTreeSel) {
$this->lastMainTreeSel = $sel;
$picked = $this->treeItemPaths[$sel] ?? '';
if (str_starts_with($picked, 'PROJECT:')) {
$targetProj = substr($picked, 8);
if ($targetProj !== '' && strcasecmp($targetProj, $this->st->formName) !== 0) {
$this->switchProject($targetProj);
}
} elseif ($picked !== '' && file_exists($picked)) {
$this->codeWin->openFile($picked);
}
}
}
private function switchProject(string $projectName): void {
$this->st->setCtrlText('txtProjectDir', $projectName);
$this->codeWin->syncProjectFolder();
$this->st->regSet('LastProject', $projectName);
foreach (array_reverse($this->st->controlIds) as $cid) {
$this->st->selectedId = $cid;
$this->canvas->deleteSelected();
}
$this->st->selectedId = 0;
$this->st->setCtrlText('propName', '');
$this->st->setCtrlText('propText', '');
$this->io->loadDesign();
$this->refreshMainTree();
$this->st->setStatus("Switched project -> {$projectName}");
}
private function layoutMainWindow(bool $force = false): void {
$ffi  = $this->st->win->ffi;
$hwnd = $this->st->win->hwnd;
if ($hwnd <= 0) return;
$rc    = $ffi->new('uint8_t[16]');
$rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
$ffi->CbordExec('GetClientRect(' . $hwnd . ', ' . $rcPtr . ')');
$cw = (int)$ffi->cast('int32_t*', FFI::addr($rc[8]))[0];
$ch = (int)$ffi->cast('int32_t*', FFI::addr($rc[12]))[0];
if ($cw <= 0 || $ch <= 0) return;
if (!$force && $cw === $this->lastWinW && $ch === $this->lastWinH) return;
$this->lastWinW = $cw;
$this->lastWinH = $ch;
$pad     = 12;
$topY    = 46;
$statusH = 24;
$statusY = max(240, $ch - $statusH - 8);
$statusW = max(320, $cw - ($pad * 2));
$panelH  = max(220, $statusY - $topY - 8);
$leftW   = 190;
$propsW  = 250;
$propsX  = max(460, $cw - $propsW - $pad);
$canvasX = $pad + $leftW + 10;
$canvasY = $topY + 7;
$canvasW = max(240, $propsX - $canvasX - 10);
$canvasH = max(200, $statusY - $canvasY - 8);
$this->st->canvasX = $canvasX;
$this->st->canvasY = $canvasY;
$this->st->canvasW = $canvasW;
$this->st->canvasH = $canvasH;
$hToolbox = $this->st->ctrls->get('grpToolbox');
$hLblTree = $this->st->ctrls->get('lblProjTree');
$hTree    = $this->st->ctrls->get('projectTree');
$hCanvas  = $this->st->ctrls->get('formCanvas');
$hProps   = $this->st->ctrls->get('grpProps');
$hStatus  = $this->st->ctrls->get('statusLabel');
if ($hToolbox > 0) $ffi->CbordExec('SetWindowPos(' . $hToolbox . ', 0, ' . $pad . ', ' . $topY . ', ' . $leftW . ', ' . $panelH . ', 20)');
$toolKeys = ['toolButton', 'toolTextBox', 'toolLabel', 'toolCheckBox', 'toolComboBox', 'toolListBox', 'toolProgress'];
foreach ($toolKeys as $idx => $tKey) {
$hTool = $this->st->ctrls->get($tKey);
if ($hTool > 0) {
$ty = 72 + ($idx * 36);
$ffi->CbordExec('SetWindowPos(' . $hTool . ', 0, ' . ($pad + 12) . ', ' . $ty . ', ' . ($leftW - 24) . ', 30, 20)');
}
}
if ($hLblTree > 0) $ffi->CbordExec('SetWindowPos(' . $hLblTree . ', 0, ' . ($pad + 12) . ', 328, ' . ($leftW - 24) . ', 20, 20)');
if ($hTree > 0)    $ffi->CbordExec('SetWindowPos(' . $hTree . ', 0, ' . ($pad + 12) . ', 350, ' . ($leftW - 24) . ', ' . max(100, $panelH - 314) . ', 20)');
if ($hCanvas > 0)  $ffi->CbordExec('SetWindowPos(' . $hCanvas . ', 0, ' . $canvasX . ', ' . $canvasY . ', ' . $canvasW . ', ' . $canvasH . ', 20)');
if ($hProps > 0)   $ffi->CbordExec('SetWindowPos(' . $hProps . ', 0, ' . $propsX . ', ' . $topY . ', ' . $propsW . ', ' . $panelH . ', 20)');
$propRows = [
['lblName', 'propName', 76, 74],
['lblText', 'propText', 108, 106],
['lblX',    'propX',    140, 138],
['lblY',    'propY',    172, 170],
['lblW',    'propW',    204, 202],
['lblH',    'propH',    236, 234],
];
$editW = $propsW - 92;
foreach ($propRows as [$lblKey, $editKey, $ly, $ey]) {
$hLbl  = $this->st->ctrls->get($lblKey);
$hEdit = $this->st->ctrls->get($editKey);
if ($hLbl > 0)  $ffi->CbordExec('SetWindowPos(' . $hLbl . ', 0, ' . ($propsX + 12) . ', ' . $ly . ', 64, 22, 20)');
if ($hEdit > 0) $ffi->CbordExec('SetWindowPos(' . $hEdit . ', 0, ' . ($propsX + 80) . ', ' . $ey . ', ' . $editW . ', 24, 20)');
}
$hApply = $this->st->ctrls->get('btnApplyProps');
if ($hApply > 0) $ffi->CbordExec('SetWindowPos(' . $hApply . ', 0, ' . ($propsX + 12) . ', 274, ' . ($propsW - 24) . ', 30, 20)');
if ($hStatus > 0)  $ffi->CbordExec('SetWindowPos(' . $hStatus . ', 0, ' . $pad . ', ' . $statusY . ', ' . $statusW . ', ' . $statusH . ', 20)');
$ffi->CbordExec('InvalidateRect(' . $hwnd . ', 0, 1)');
}
private function isButtonClicked(string $ctrlKey): bool {
$hBtn = $this->st->ctrls->get($ctrlKey);
if ($hBtn <= 0) return false;
$state   = (int)$this->st->win->ffi->CbordExec('SendMessageA(' . $hBtn . ', 0x00F2, 0, 0)');
$isDown  = (($state & 0x0004) !== 0);
$wasDown = $this->btnStates[$ctrlKey] ?? false;
$this->btnStates[$ctrlKey] = $isDown;
return ($wasDown && !$isDown);
}
}