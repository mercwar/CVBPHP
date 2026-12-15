<?php
require_once __DIR__ . '\designer_scintilla.php';
require_once __DIR__ . '\designer_codetree.php';
require_once __DIR__ . '\designer_codefuncs.php';
require_once __DIR__ . '\designer_codewin_ui.php';

class AvisDesignerCodeWin {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private AvisDesignerScintilla $editor;
    private AvisDesignerCodeTree $tree;
    private AvisDesignerCodeFuncs $funcs;
    private AvisDesignerCodeWinUI $ui;

    private bool $saveDown = false;
    private bool $formatDown = false;
    private bool $closeDown = false;
    private string $activeFilePath = '';
    private int $lastFontIdx = -1;
    private int $lastSizeIdx = -1;

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io) {
        $this->st     = $st;
        $this->io     = $io;
        $this->editor = new AvisDesignerScintilla($st);
        $this->tree   = new AvisDesignerCodeTree($st);
        $this->funcs  = new AvisDesignerCodeFuncs($st);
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

        $this->ui->ensureWindow($this->tree, $this->editor, $this->funcs);
        $this->ui->layoutInnerCanvas($this->tree, $this->editor, $this->funcs, true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
        $this->editor->setText($codeText, false);
        $this->funcs->refresh($codeText);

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

        $this->ui->ensureWindow($this->tree, $this->editor, $this->funcs);
        $this->ui->layoutInnerCanvas($this->tree, $this->editor, $this->funcs, true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
        $this->editor->setText($codeText, false);
        $this->editor->gotoPos(0);
        $this->funcs->refresh($codeText);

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
            $this->lastFontIdx = -1;
            $this->lastSizeIdx = -1;
            $this->ui->closeAndReset($this->tree, $this->editor, $this->funcs, false);
            return;
        }

        $this->ui->layoutInnerCanvas($this->tree, $this->editor, $this->funcs, false);
        $this->ui->trackBounds();
        $this->ui->paintOverlay();
        $this->pollFontSelector();

        // Jump to function when clicked in right-hand Function Browser
        $funcPos = $this->funcs->pollSelection();
        if ($funcPos >= 0) {
            $this->editor->gotoPos($funcPos);
            $ffi->CbordExec('SetFocus(' . $this->editor->hwnd . ')');
        }

        $picked = $this->tree->pollSelection();
        if ($picked !== '') {
            if (str_starts_with($picked, 'ACTION:NEW_FOLDER:')) {
                $baseDir = substr($picked, 18);
                $name    = $this->promptName('New Folder Name', 'assets');
                if ($name !== '') {
                    $newPath = rtrim($baseDir, '\\/') . '\\' . $name;
                    if (!is_dir($newPath)) {
                        @mkdir($newPath, 0777, true);
                    }
                    if ($this->st->rootFfi !== null) {
                        $this->st->rootFfi->AvisRoot_EnsureDirW($this->st->toWide($newPath));
                    }
                    $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
                    $this->st->setStatus("Created folder -> {$name}");
                }
            } elseif ($picked === 'ACTION:NEW_PROJECT') {
                $name = $this->promptName('New Project Name', 'App_' . date('His'));
                if ($name !== '') {
                    $this->st->setCtrlText('txtProjectDir', $name . '.avis');
                    $this->syncProjectFolder();
                    $this->st->regSet('LastProject', $name);
                    $newCodePath = $this->st->projectDir . '\\' . $this->st->formName . '.code.php';
                    $stubs       = $this->io->buildCodeBehindStubs('', $this->io->collectControlsSpec());
                    $this->io->writeFile($newCodePath, $stubs);
                    $this->openFile($newCodePath);
                    $this->st->setStatus("Created project -> {$name}");
                }
            } elseif (str_starts_with($picked, 'PROJECT:')) {
                $targetProj = substr($picked, 8);
                if ($targetProj !== '' && strcasecmp($targetProj, $this->st->formName) !== 0) {
                    $this->st->setCtrlText('txtProjectDir', $targetProj . '.avis');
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
            $this->funcs->refresh($out, $ext);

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
            $ext       = strtolower(pathinfo($this->activeFilePath, PATHINFO_EXTENSION));
            $formatted = $this->editor->prettyPrintPhp($this->editor->getText());
            $this->editor->setText($formatted, false);
            $this->funcs->refresh($formatted, $ext);
            $label = $this->activeFilePath !== '' ? basename($this->activeFilePath) : "{$this->st->formName}.code.php";
            $this->st->setStatus("Formatted & highlighted {$label}");
        }

        if ($this->isBtnReleased($this->ui->hCloseBtn, $this->closeDown)) {
            $this->lastFontIdx = -1;
            $this->lastSizeIdx = -1;
            $this->ui->closeAndReset($this->tree, $this->editor, $this->funcs, true);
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
    private function pollFontSelector(): void {
        if ($this->ui->hFontCombo <= 0 || $this->ui->hSizeCombo <= 0) return;
        $ffi = $this->st->win->ffi;

        $fIdx = (int)$ffi->CbordExec("SendMessageA({$this->ui->hFontCombo}, 0x0147, 0, 0)");
        $sIdx = (int)$ffi->CbordExec("SendMessageA({$this->ui->hSizeCombo}, 0x0147, 0, 0)");

        if ($fIdx < 0 || $sIdx < 0) return;
        if ($fIdx === $this->lastFontIdx && $sIdx === $this->lastSizeIdx) return;

        $this->lastFontIdx = $fIdx;
        $this->lastSizeIdx = $sIdx;

        $sizes    = array(8, 9, 10, 11, 12, 13, 14, 16, 18, 20, 22, 24, 28, 32);
        $fontName = $this->ui->getSelectedFontName();
        $fontSize = (int)($sizes[$sIdx] ?? 11);

        $this->editor->setFont($fontName, $fontSize);
        $this->st->regSet('CodeFontName', $fontName);
        $this->st->regSet('CodeFontSize', (string)$fontSize);
        $this->st->setStatus("Editor Font -> {$fontName} ({$fontSize}pt)");
    }


    public function syncProjectFolder(): void {
        $rawDir = trim($this->st->getCtrlText('txtProjectDir'));
        $rawDir = preg_replace('/\.avis$/i', '', $rawDir);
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

    public function promptName(string $title, string $defaultText): string {
        $ffi    = $this->st->win->ffi;
        $hInst  = $this->st->win->hInst;
        $hOwner = $this->ui->hCodeWin > 0 ? $this->ui->hCodeWin : $this->st->win->hwnd;

        $escTitle = addslashes($title);
        $escDef   = addslashes($defaultText);

        $hDlg = (int)$ffi->CbordExec(
            'CreateWindowExA(0x00000101, "#32770", "' . $escTitle . '", 0x90C80080, 420, 300, 340, 145, ' . $hOwner . ', 0, ' . $hInst . ', 0)'
        );
        if ($hDlg <= 0) {
            return preg_replace('/[^A-Za-z0-9_-]/', '_', $defaultText);
        }

        $hEdit = (int)$ffi->CbordExec(
            'CreateWindowExA(0x00000200, "EDIT", "' . $escDef . '", 0x50010080, 16, 18, 292, 26, ' . $hDlg . ', 101, ' . $hInst . ', 0)'
        );
        $hOk = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", "Create", 0x50010001, 132, 60, 84, 28, ' . $hDlg . ', 1, ' . $hInst . ', 0)'
        );
        $hCancel = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", "Cancel", 0x50010000, 224, 60, 84, 28, ' . $hDlg . ', 2, ' . $hInst . ', 0)'
        );

        if ($this->st->hUiFont > 0) {
            $ffi->CbordExec("SendMessageA($hEdit, 0x0030, {$this->st->hUiFont}, 1)");
            $ffi->CbordExec("SendMessageA($hOk, 0x0030, {$this->st->hUiFont}, 1)");
            $ffi->CbordExec("SendMessageA($hCancel, 0x0030, {$this->st->hUiFont}, 1)");
        }

        $ffi->CbordExec("ShowWindow($hDlg, 5)");
        $ffi->CbordExec("SetFocus($hEdit)");
        $ffi->CbordExec("SendMessageA($hEdit, 0x00B1, 0, -1)");

        $msg    = $ffi->new('uint8_t[48]');
        $msgPtr = (int)$ffi->cast('intptr_t', FFI::addr($msg))->cdata;
        $result = '';

        while ($ffi->CbordExec("IsWindow($hDlg)") > 0) {
            while ($ffi->CbordExec("PeekMessageA($msgPtr, 0, 0, 0, 1)") > 0) {
                $ffi->CbordExec("TranslateMessage($msgPtr)");
                $ffi->CbordExec("DispatchMessageA($msgPtr)");
            }

            $okDown = (((int)$ffi->CbordExec("SendMessageA($hOk, 0x00F2, 0, 0)") & 0x0004) !== 0);
            $caDown = (((int)$ffi->CbordExec("SendMessageA($hCancel, 0x00F2, 0, 0)") & 0x0004) !== 0);
            $enter  = (((int)$ffi->CbordExec("GetAsyncKeyState(13)") & 0x8000) !== 0);
            $escKey = (((int)$ffi->CbordExec("GetAsyncKeyState(27)") & 0x8000) !== 0);

            if ($okDown || $enter) {
                $buf = $ffi->new('char[260]');
                $ptr = (int)$ffi->cast('intptr_t', FFI::addr($buf))->cdata;
                $ffi->CbordExec("GetWindowTextA($hEdit, $ptr, 260)");
                $result = preg_replace('/[^A-Za-z0-9_-]/', '_', trim(FFI::string($buf)));
                $ffi->CbordExec("DestroyWindow($hDlg)");
                break;
            }
            if ($caDown || $escKey) {
                $ffi->CbordExec("DestroyWindow($hDlg)");
                break;
            }
            $ffi->CbordExec("Sleep(15)");
        }

        return $result;
    }
}
