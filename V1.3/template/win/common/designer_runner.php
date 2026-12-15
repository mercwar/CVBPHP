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

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->st        = new AvisDesignerState($win, $ctrls);
        $this->inspector = new AvisDesignerInspector($this->st);
        $this->canvas    = new AvisDesignerCanvas($this->st, $this->inspector);
        $this->io        = new AvisDesignerIO($this->st, $this->canvas);
        $this->codeWin   = new AvisDesignerCodeWin($this->st, $this->io);
    }

    public function init(array $step): void {
        $this->st->initLibs($step);
        $this->codeWin->syncProjectFolder();
        $this->styleMainTree();
        $this->refreshMainTree();
        $this->layoutMainWindow(true);

        $trk = $this->st->trackFfi ? 'ONLINE' : 'OFFLINE';
        $fio = $this->st->fioFfi ? 'ONLINE' : 'OFFLINE';
        $this->st->setStatus("VB Form Designer Ready | Tracker: {$trk} | FIO: {$fio} | Double-click any control or select a mod in Project Tree");
    }

    public function tick(): void {
        $this->layoutMainWindow(false);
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
            $modPath = $this->io->createMod();
            $this->refreshMainTree();
            if ($modPath !== '') {
                $this->codeWin->openFile($modPath);
            }
        }
        if ($this->isButtonClicked('btnSaveForm')) {
            $this->codeWin->syncProjectFolder();
            $this->io->saveDesign();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnLoadForm')) {
            $this->codeWin->syncProjectFolder();
            $this->io->loadDesign();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnViewCode')) {
            $rec = $this->st->selectedId > 0 ? $this->st->getRecord($this->st->selectedId) : null;
            $this->codeWin->openForControl($rec);
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnExportRc')) {
            $this->codeWin->syncProjectFolder();
            $this->io->exportRunnableApp();
            $this->refreshMainTree();
        }
        if ($this->isButtonClicked('btnRunApp')) {
            $this->codeWin->syncProjectFolder();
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
        $this->st->shutdown();
    }

    private function styleMainTree(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4381, 0, 1577236)');  // 0x00181114 dark bg
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4382, 0, 11132920)'); // gold/ivory text
    }

    private function refreshMainTree(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;

        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4353, 0, -65536)');
        $this->treeItemPaths   = [];
        $this->lastMainTreeSel = 0;

        $dir       = rtrim($this->st->projectDir, '\\/');
        $hRootNode = $this->insertMainTreeNode($hTree, 0, $this->st->formName, '');

        $topFiles = glob($dir . '\\*.*') ?: [];
        sort($topFiles);
        foreach ($topFiles as $f) {
            if (!is_file($f)) continue;
            $real = realpath($f) ?: $f;
            $this->insertMainTreeNode($hTree, $hRootNode, basename($real), $real);
        }

        $modsDir = $dir . '\\mods';
        if (is_dir($modsDir)) {
            $hModsNode = $this->insertMainTreeNode($hTree, $hRootNode, 'mods', '');
            $modFiles  = glob($modsDir . '\\*.php') ?: [];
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
            if ($picked !== '' && file_exists($picked)) {
                $this->codeWin->openFile($picked);
            }
        }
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

        $statusY  = max(200, $ch - 32);
        $statusW  = max(300, $cw - 28);
        $panelH   = max(200, $statusY - 54);
        $propsW   = 234;
        $propsX   = max(420, $cw - $propsW - 14);
        $canvasX  = 186;
        $canvasY  = 53;
        $canvasW  = max(220, $propsX - $canvasX - 12);
        $canvasH  = max(180, $statusY - $canvasY - 8);

        $this->st->canvasX = $canvasX;
        $this->st->canvasY = $canvasY;
        $this->st->canvasW = $canvasW;
        $this->st->canvasH = $canvasH;

        $hToolbox = $this->st->ctrls->get('grpToolbox');
$hTree    = $this->st->ctrls->get('projectTree');
$hCanvas  = $this->st->ctrls->get('formCanvas');
$hProps   = $this->st->ctrls->get('grpProps');
$hStatus  = $this->st->ctrls->get('statusLabel');
if ($hToolbox > 0) $ffi->CbordExec('SetWindowPos(' . $hToolbox . ', 0, 14, 46, 160, ' . $panelH . ', 20)');
if ($hTree > 0)    $ffi->CbordExec('SetWindowPos(' . $hTree . ', 0, 26, 350, 136, ' . max(80, $panelH - 316) . ', 20)');
if ($hCanvas > 0)  $ffi->CbordExec('SetWindowPos(' . $hCanvas . ', 0, ' . $canvasX . ', ' . $canvasY . ', ' . $canvasW . ', ' . $canvasH . ', 20)');
if ($hProps > 0)   $ffi->CbordExec('SetWindowPos(' . $hProps . ', 0, ' . $propsX . ', 46, ' . $propsW . ', ' . $panelH . ', 20)');
if ($hStatus > 0)  $ffi->CbordExec('SetWindowPos(' . $hStatus . ', 0, 14, ' . $statusY . ', ' . $statusW . ', 24, 20)');
// Reposition property controls inside grpProps when window width stretches
$propRows = [
['lblName', 'propName', 76, 74],
['lblText', 'propText', 108, 106],
['lblX',    'propX',    140, 138],
['lblY',    'propY',    172, 170],
['lblW',    'propW',    204, 202],
['lblH',    'propH',    236, 234],
];
foreach ($propRows as [$lblKey, $editKey, $ly, $ey]) {
$hLbl  = $this->st->ctrls->get($lblKey);
$hEdit = $this->st->ctrls->get($editKey);
if ($hLbl > 0)  $ffi->CbordExec('SetWindowPos(' . $hLbl . ', 0, ' . ($propsX + 12) . ', ' . $ly . ', 64, 22, 20)');
if ($hEdit > 0) $ffi->CbordExec('SetWindowPos(' . $hEdit . ', 0, ' . ($propsX + 80) . ', ' . $ey . ', 140, 24, 20)');
}
$hApply = $this->st->ctrls->get('btnApplyProps');
if ($hApply > 0) $ffi->CbordExec('SetWindowPos(' . $hApply . ', 0, ' . ($propsX + 12) . ', 274, 208, 30, 20)');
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