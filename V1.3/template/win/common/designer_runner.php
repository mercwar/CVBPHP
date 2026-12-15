<?php
require_once __DIR__ . '\designer\designer_state.php';
require_once __DIR__ . '\designer\designer_inspector.php';
require_once __DIR__ . '\designer\designer_canvas.php';
require_once __DIR__ . '\designer\designer_io.php';
require_once __DIR__ . '\designer\designer_codewin.php';
require_once __DIR__ . '\designer\designer_maintree.php';
require_once __DIR__ . '\designer\designer_mainlayout.php';

class AvisDesignerRunner {
    private AvisDesignerState $st;
    private AvisDesignerInspector $inspector;
    private AvisDesignerCanvas $canvas;
    private AvisDesignerIO $io;
    private AvisDesignerCodeWin $codeWin;
    private AvisDesignerMainTree $mainTree;
    private AvisDesignerMainLayout $mainLayout;
    private array $btnStates = [];

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->st         = new AvisDesignerState($win, $ctrls);
        $this->inspector  = new AvisDesignerInspector($this->st);
        $this->canvas     = new AvisDesignerCanvas($this->st, $this->inspector);
        $this->io         = new AvisDesignerIO($this->st, $this->canvas);
        $this->codeWin    = new AvisDesignerCodeWin($this->st, $this->io);
        $this->mainTree   = new AvisDesignerMainTree($this->st, $this->canvas, $this->io, $this->codeWin);
        $this->mainLayout = new AvisDesignerMainLayout($this->st, $this->io, $this->codeWin);
    }

    public function init(array $step): void {
        $this->st->initLibs($step);
        $this->mainLayout->restoreSession();
        $this->codeWin->syncProjectFolder();
        $this->mainTree->style();
        $this->mainTree->refresh();
        $this->mainLayout->layout(true);

        $trk = $this->st->trackFfi ? 'ONLINE' : 'OFFLINE';
        $fio = $this->st->fioFfi ? 'ONLINE' : 'OFFLINE';
        $reg = $this->st->regFfi ? 'ONLINE' : 'OFFLINE';
        $this->st->setStatus("VB Form Designer Ready | Tracker: {$trk} | FIO: {$fio} | Reg: {$reg}");
    }
    private function deleteDirRecursive(string $dirPath): void {
        if (!is_dir($dirPath)) return;
        foreach (scandir($dirPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $full = $dirPath . '\\' . $entry;
            if (is_dir($full)) {
                $this->deleteDirRecursive($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dirPath);
    }

    public function tick(): void {
        $this->mainLayout->layout(false);
        $this->mainLayout->trackBounds();
        $this->mainTree->poll();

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
            $this->mainTree->refresh();
            if ($modPath !== '') {
                $this->codeWin->openFile($modPath);
            }
        }
        if ($this->isButtonClicked('btnSaveForm')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->saveDesign();
            $this->mainTree->refresh();
        }
        if ($this->isButtonClicked('btnLoadForm')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->loadDesign();
            $this->mainTree->refresh();
        }
        if ($this->isButtonClicked('btnViewCode')) {
            $rec = $this->st->selectedId > 0 ? $this->st->getRecord($this->st->selectedId) : null;
            $this->codeWin->openForControl($rec);
            $this->st->regSet('LastProject', $this->st->formName);
            $this->mainTree->refresh();
        }
        if ($this->isButtonClicked('btnExportRc')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $this->io->exportRunnableApp();
            $this->mainTree->refresh();
        }
        if ($this->isButtonClicked('btnRunApp')) {
            $this->codeWin->syncProjectFolder();
            $this->st->regSet('LastProject', $this->st->formName);
            $avisFile = $this->st->projectDir . '\\' . $this->st->formName . '.avis';
            if (!file_exists($avisFile)) {
                $this->io->exportRunnableApp();
                $this->mainTree->refresh();
            }
            $escFile = str_replace(['\\', '"'], ['\\\\', '\"'], $avisFile);
            $this->st->win->ffi->CbordExec('ShellExecuteA(0, "open", "' . $escFile . '", "", "", 1)');
            $this->st->setStatus("Launched {$avisFile}");
        }
        if ($this->isButtonClicked('btnRenameProj')) {
            $this->codeWin->syncProjectFolder();
            $oldName = $this->st->formName;
            $oldDir  = $this->st->projectDir;
            $newName = $this->codeWin->promptName('Rename Project & .avis Entry', $oldName);
            $newName = preg_replace('/\.avis$/i', '', $newName);

            if ($newName !== '' && strcasecmp($newName, $oldName) !== 0) {
                $newDir = dirname($oldDir) . '\\' . $newName;
                if (!is_dir($newDir) && is_dir($oldDir)) {
                    @rename($oldDir, $newDir);
                    // Rename internal project files (<oldName>.* -> <newName>.*)
                    foreach (glob($newDir . '\\' . $oldName . '.*') ?: [] as $oldFile) {
                        $ext = substr(basename($oldFile), strlen($oldName));
                        @rename($oldFile, $newDir . '\\' . $newName . $ext);
                    }
                    // Update .rc RCDATA reference to <newName>.json
                    $rcFile = $newDir . '\\' . $newName . '.rc';
                    if (file_exists($rcFile)) {
                        $this->io->writeFile($rcFile, '101 RCDATA "' . $newName . '.json"' . "\r\n");
                    }
                }
                $this->mainTree->switchProject($newName);
                $this->st->setStatus("Renamed {$oldName}.avis -> {$newName}.avis");
            }
        }

        if ($this->isButtonClicked('btnDeleteProj')) {
            $this->codeWin->syncProjectFolder();
            $targetName = $this->st->formName;
            $targetDir  = $this->st->projectDir;

            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Delete project ' . addslashes($targetName) . ' and its .avis entry?", "Confirm Delete", 36)'
            );
            // 6 = IDYES
            if ($confirm === 6 && is_dir($targetDir)) {
                $this->deleteDirRecursive($targetDir);

                // Switch to another existing project or fallback to MyFirstApp
                $projectsRoot = dirname($targetDir);
                $nextProj     = 'MyFirstApp';
                foreach (scandir($projectsRoot) ?: [] as $entry) {
                    if ($entry !== '.' && $entry !== '..' && is_dir($projectsRoot . '\\' . $entry)) {
                        $nextProj = $entry;
                        break;
                    }
                }
                $this->mainTree->switchProject($nextProj);
                $this->st->setStatus("Deleted project {$targetName}");
            }
        }
        if ($this->isButtonClicked('btnDeleteFile')) {
            if (!$this->mainTree->deleteSelectedItem()) {
                $this->st->setStatus('Select a file or subfolder in the Project Tree first to delete it.');
            }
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
