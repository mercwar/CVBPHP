<?php
require_once __DIR__ . '\designer_scintilla.php';
require_once __DIR__ . '\designer_codetree.php';
require_once __DIR__ . '\designer_codewin_ui.php';

class AvisDesignerCodeWin {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private AvisDesignerScintilla $editor;
    private AvisDesignerCodeTree $tree;
    private AvisDesignerCodeWinUI $ui;

    private bool $saveDown = false;
    private bool $formatDown = false;
    private bool $closeDown = false;
    private string $activeFilePath = '';

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io) {
        $this->st     = $st;
        $this->io     = $io;
        $this->editor = new AvisDesignerScintilla($st);
        $this->tree   = new AvisDesignerCodeTree($st);
        $this->ui     = new AvisDesignerCodeWinUI($st);
    }

    public function openForControl(?array $rec = null): void {
        $this->syncProjectFolder();

        $codePath             = $this->st->projectDir . '\\' . $this->st->formName . '.code.php';
        $this->activeFilePath = $codePath;

        $existing = $this->io->readFile($codePath);
        $controls = $this->io->collectControlsSpec();
        $rawCode  = $this->io->buildCodeBehindStubs($existing, $controls);
        $codeText = $this->editor->prettyPrintPhp($rawCode);
        $this->io->writeFile($codePath, $codeText);

        $targetFunc = 'Form_Load';
        if ($rec !== null) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)$rec['name']);
            $cls  = strtoupper((string)$rec['class']);
            if ($cls === 'BUTTON') {
                $targetFunc = "{$name}_Click";
            } elseif ($cls === 'EDIT' || $cls === 'COMBOBOX' || $cls === 'LISTBOX') {
                $targetFunc = "{$name}_Change";
            }
        }

        $this->ui->ensureWindow($this->tree, $this->editor);
        $this->ui->layoutInnerCanvas($this->tree, $this->editor, true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
        $this->editor->setText($codeText, false);

        $pos = strpos($codeText, "function {$targetFunc}(");
        if ($pos !== false) {
            $this->editor->gotoPos($pos);
        }

        $this->st->regSet('LastProject', $this->st->formName);
        $this->st->regSet('LastCodeFile', $this->activeFilePath);
        $this->ui->activateAndPaint("[ {$this->st->formName}.code.php // {$targetFunc} ]", $this->editor->hwnd);
        $this->st->setStatus("Editing {$targetFunc}() in {$codePath}");
    }

    public function openFile(string $filePath): void {
        $this->syncProjectFolder();
        $this->activeFilePath = $filePath;

        $rawCode  = $this->io->readFile($filePath);
        $ext      = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $codeText = ($ext === 'php' || $ext === 'avis')
            ? $this->editor->prettyPrintPhp($rawCode)
            : $rawCode;

        if ($codeText !== $rawCode && $rawCode !== '') {
            $this->io->writeFile($filePath, $codeText);
        }

        $this->ui->ensureWindow($this->tree, $this->editor);
        $this->ui->layoutInnerCanvas($this->tree, $this->editor, true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
        $this->editor->setText($codeText, false);
        $this->editor->gotoPos(0);

        $this->st->regSet('LastProject', $this->st->formName);
        $this->st->regSet('LastCodeFile', $this->activeFilePath);

        $relLabel = str_replace($this->st->projectDir . '\\', '', $filePath);
        $this->ui->activateAndPaint("[ {$this->st->formName} // {$relLabel} ]", $this->editor->hwnd);
        $this->st->setStatus("Loaded {$relLabel}");
    }

    public function tick(): void {
        if ($this->ui->hCodeWin <= 0) return;
        $ffi = $this->st->win->ffi;

        if ($ffi->CbordExec('IsWindow(' . $this->ui->hCodeWin . ')') <= 0) {
            $this->ui->closeAndReset($this->tree, $this->editor, false);
            return;
        }

        $this->ui->layoutInnerCanvas($this->tree, $this->editor, false);
        $this->ui->trackBounds();
        $this->ui->paintOverlay();

        $picked = $this->tree->pollSelection();
        if ($picked !== '') {
            if (str_starts_with($picked, 'PROJECT:')) {
                $targetProj = substr($picked, 8);
                if ($targetProj !== '' && strcasecmp($targetProj, $this->st->formName) !== 0) {
                    $this->st->setCtrlText('txtProjectDir', $targetProj);
                    $this->syncProjectFolder();
                    $this->io->loadDesign();

                    $newCodePath = $this->st->projectDir . '\\' . $this->st->formName . '.code.php';
                    if (!file_exists($newCodePath)) {
                        $stubs = $this->io->buildCodeBehindStubs('', $this->io->collectControlsSpec());
                        $this->io->writeFile($newCodePath, $stubs);
                    }
                    $this->openFile($newCodePath);
                    $this->st->setStatus("Switched project -> {$targetProj}");
                }
            } elseif (file_exists($picked) && strcasecmp($picked, $this->activeFilePath) !== 0) {
                $this->openFile($picked);
            }
        }

        if ($this->isBtnReleased($this->ui->hSaveBtn, $this->saveDown)) {
            $this->syncProjectFolder();
            $ext = strtolower(pathinfo($this->activeFilePath, PATHINFO_EXTENSION));
            $raw = $this->editor->getText();
            $out = ($ext === 'php' || $ext === 'avis') ? $this->editor->prettyPrintPhp($raw) : $raw;
            $this->editor->setText($out, false);

            $mainCodePath = $this->st->projectDir . '\\' . $this->st->formName . '.code.php';
            if ($this->activeFilePath !== '' && strcasecmp($this->activeFilePath, $mainCodePath) !== 0) {
                $this->io->writeFile($this->activeFilePath, $out);
                $this->io->exportRunnableApp();
                $this->st->setStatus("Saved " . basename($this->activeFilePath) . " & built {$this->st->formName}.avis");
            } else {
                $this->io->exportRunnableApp($out);
            }
            $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
        }

        if ($this->isBtnReleased($this->ui->hFormatBtn, $this->formatDown)) {
            $formatted = $this->editor->prettyPrintPhp($this->editor->getText());
            $this->editor->setText($formatted, false);
            $label = $this->activeFilePath !== '' ? basename($this->activeFilePath) : "{$this->st->formName}.code.php";
            $this->st->setStatus("Formatted & highlighted {$label}");
        }

        if ($this->isBtnReleased($this->ui->hCloseBtn, $this->closeDown)) {
            $this->ui->closeAndReset($this->tree, $this->editor, true);
        }
    }

    private function isBtnReleased(int $hBtn, bool &$wasDown): bool {
        if ($hBtn <= 0) return false;
        $st      = (int)$this->st->win->ffi->CbordExec('SendMessageA(' . $hBtn . ', 0x00F2, 0, 0)');
        $isDown  = (($st & 0x0004) !== 0);
        $clicked = ($wasDown && !$isDown);
        $wasDown = $isDown;
        return $clicked;
    }

    public function syncProjectFolder(): void {
        $rawDir = trim($this->st->getCtrlText('txtProjectDir'));
        $clean  = preg_replace('/[^A-Za-z0-9_-]/', '_', $rawDir);
        if ($clean === '') {
            $clean = 'UntitledApp';
        }

        $designerDir  = realpath(__DIR__ . '\\..\\..\\designer') ?: (__DIR__ . '\\..\\..\\designer');
        $baseProjects = rtrim($designerDir, '\\/') . '\\projects';
        $targetDir    = $baseProjects . '\\' . $clean;

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0777, true);
        }
        if ($this->st->rootFfi !== null) {
            $this->st->rootFfi->AvisRoot_EnsureDirW($this->st->toWide($targetDir));
        }

        $this->st->projectDir = $targetDir;
        $this->st->formName   = $clean;
    }
}
