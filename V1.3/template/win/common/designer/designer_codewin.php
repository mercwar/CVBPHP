<?php
require_once __DIR__ . '\designer_scintilla.php';

class AvisDesignerCodeWin {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private AvisDesignerScintilla $editor;
    private ?AvisThemeRunner $codeTheme = null;

    private int $hCodeWin = 0;
    private int $hSaveBtn = 0;
    private int $hFormatBtn = 0;
    private int $hCloseBtn = 0;
    private int $hFileCombo = 0;
    private int $lastComboIdx = -1;
    private array $comboFiles = [];
    private bool $classRegistered = false;
    private bool $saveDown = false;
    private bool $formatDown = false;
    private bool $closeDown = false;
    private string $activeFilePath = '';

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io) {
        $this->st     = $st;
        $this->io     = $io;
        $this->editor = new AvisDesignerScintilla($st);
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

        if ($this->hCodeWin <= 0 || $this->st->win->ffi->CbordExec('IsWindow(' . $this->hCodeWin . ')') <= 0) {
            $this->createCodeWindow();
        }

        $this->refreshFileDropdown();
        $this->editor->setText($codeText, false);

        $pos = strpos($codeText, "function {$targetFunc}(");
        if ($pos !== false) {
            $this->editor->gotoPos($pos);
        }

        $title = addslashes("[ {$this->st->formName}.code.php // {$targetFunc} ]");
        $this->st->win->ffi->CbordExec('SetWindowTextA(' . $this->hCodeWin . ', "' . $title . '")');
        $this->st->win->ffi->CbordExec('ShowWindow(' . $this->hCodeWin . ', 5)');
        $this->st->win->ffi->CbordExec('SetForegroundWindow(' . $this->hCodeWin . ')');
        $this->st->win->ffi->CbordExec('SetFocus(' . $this->editor->hwnd . ')');

        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay(true);
        }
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

        if ($this->hCodeWin <= 0 || $this->st->win->ffi->CbordExec('IsWindow(' . $this->hCodeWin . ')') <= 0) {
            $this->createCodeWindow();
        }

        $this->refreshFileDropdown();
        $this->editor->setText($codeText, false);
        $this->editor->gotoPos(0);

        $relLabel = str_replace($this->st->projectDir . '\\', '', $filePath);
        $title    = addslashes("[ {$this->st->formName} // {$relLabel} ]");
        $this->st->win->ffi->CbordExec('SetWindowTextA(' . $this->hCodeWin . ', "' . $title . '")');
        $this->st->win->ffi->CbordExec('ShowWindow(' . $this->hCodeWin . ', 5)');
        $this->st->win->ffi->CbordExec('SetForegroundWindow(' . $this->hCodeWin . ')');
        $this->st->win->ffi->CbordExec('SetFocus(' . $this->editor->hwnd . ')');

        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay(true);
        }
        $this->st->setStatus("Loaded {$relLabel}");
    }

    public function refreshFileDropdown(): void {
        if ($this->hFileCombo <= 0) return;
        $ffi = $this->st->win->ffi;

        // CB_RESETCONTENT = 0x014B
        $ffi->CbordExec('SendMessageA(' . $this->hFileCombo . ', 0x014B, 0, 0)');
        $this->comboFiles = [];

        $dir = rtrim($this->st->projectDir, '\\/');
        $mainCode = $dir . '\\' . $this->st->formName . '.code.php';
        if (file_exists($mainCode)) {
            $this->comboFiles[] = $mainCode;
        }

        foreach (glob($dir . '\\mods\\*.php') ?: [] as $modFile) {
            $this->comboFiles[] = realpath($modFile) ?: $modFile;
        }

        foreach (glob($dir . '\\*.php') ?: [] as $phpFile) {
            $real = realpath($phpFile) ?: $phpFile;
            if (strcasecmp($real, $mainCode) !== 0 && !in_array($real, $this->comboFiles, true)) {
                $this->comboFiles[] = $real;
            }
        }

        $selectedIdx = 0;
        foreach ($this->comboFiles as $idx => $fullPath) {
            $rel = str_replace($dir . '\\', '', $fullPath);
            $escaped = str_replace(['\\', '"'], ['\\\\', '\"'], $rel);
            // CB_ADDSTRING = 0x0143
            $ffi->CbordExec('SendMessageA(' . $this->hFileCombo . ', 0x0143, 0, "' . $escaped . '")');
            if ($this->activeFilePath !== '' && strcasecmp($fullPath, $this->activeFilePath) === 0) {
                $selectedIdx = $idx;
            }
        }

        if (count($this->comboFiles) > 0) {
            // CB_SETCURSEL = 0x014E
            $ffi->CbordExec('SendMessageA(' . $this->hFileCombo . ', 0x014E, ' . $selectedIdx . ', 0)');
            $this->lastComboIdx = $selectedIdx;
        } else {
            $this->lastComboIdx = -1;
        }
    }

    public function tick(): void {
        if ($this->hCodeWin <= 0) return;
        $ffi = $this->st->win->ffi;

        if ($ffi->CbordExec('IsWindow(' . $this->hCodeWin . ')') <= 0) {
            $this->hCodeWin     = 0;
            $this->hFileCombo   = 0;
            $this->lastComboIdx = -1;
            $this->editor->hwnd = 0;
            $this->codeTheme    = null;
            return;
        }

        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay();
        }

        if ($this->hFileCombo > 0) {
            // CB_GETCURSEL = 0x0147
            $curIdx = (int)$ffi->CbordExec('SendMessageA(' . $this->hFileCombo . ', 0x0147, 0, 0)');
            if ($curIdx >= 0 && $curIdx !== $this->lastComboIdx && isset($this->comboFiles[$curIdx])) {
                $this->lastComboIdx = $curIdx;
                $picked = $this->comboFiles[$curIdx];
                if (file_exists($picked) && strcasecmp($picked, $this->activeFilePath) !== 0) {
                    $this->openFile($picked);
                }
            }
        }

        if ($this->hSaveBtn > 0) {
            $st     = (int)$ffi->CbordExec('SendMessageA(' . $this->hSaveBtn . ', 0x00F2, 0, 0)');
            $isDown = (($st & 0x0004) !== 0);
            if ($this->saveDown && !$isDown) {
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
                $this->refreshFileDropdown();
            }
            $this->saveDown = $isDown;
        }

        if ($this->hFormatBtn > 0) {
            $st     = (int)$ffi->CbordExec('SendMessageA(' . $this->hFormatBtn . ', 0x00F2, 0, 0)');
            $isDown = (($st & 0x0004) !== 0);
            if ($this->formatDown && !$isDown) {
                $formatted = $this->editor->prettyPrintPhp($this->editor->getText());
                $this->editor->setText($formatted, false);
                $label = $this->activeFilePath !== '' ? basename($this->activeFilePath) : "{$this->st->formName}.code.php";
                $this->st->setStatus("Formatted & highlighted {$label}");
            }
            $this->formatDown = $isDown;
        }

        if ($this->hCloseBtn > 0) {
            $st     = (int)$ffi->CbordExec('SendMessageA(' . $this->hCloseBtn . ', 0x00F2, 0, 0)');
            $isDown = (($st & 0x0004) !== 0);
            if ($this->closeDown && !$isDown) {
                $ffi->CbordExec('DestroyWindow(' . $this->hCodeWin . ')');
                $this->hCodeWin   = 0;
                $this->hFileCombo = 0;
                $this->codeTheme  = null;
            }
            $this->closeDown = $isDown;
        }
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

    private function createCodeWindow(): void {
        $ffi   = $this->st->win->ffi;
        $hInst = $this->st->win->hInst;
        $hwnd  = $this->st->win->hwnd;

        if (!$this->classRegistered) {
            $hArrow      = (int)$ffi->CbordExec('LoadCursorA(0, 32512)');
            $hUser32     = (int)$ffi->CbordExec('GetModuleHandleA("user32.dll")');
            $pDefWndProc = (int)$ffi->CbordExec('GetProcAddress(' . $hUser32 . ', "DefWindowProcA")');
            $hBgBrush    = (int)$ffi->CbordExec('CreateSolidBrush(0x00181114)');

            $cls  = "AVIS_VB_CODE_WIN\0";
            $cBuf = $ffi->new("char[" . strlen($cls) . "]");
            FFI::memcpy($cBuf, $cls, strlen($cls));
            $cPtr = (int)$ffi->cast("intptr_t", FFI::addr($cBuf))->cdata;

            $wcx    = $ffi->new("uint8_t[80]");
            $wcxPtr = (int)$ffi->cast("intptr_t", FFI::addr($wcx))->cdata;
            $ffi->cast("uint32_t*", FFI::addr($wcx[0]))[0]  = 80;
            $ffi->cast("uint32_t*", FFI::addr($wcx[4]))[0]  = 3;
            $ffi->cast("intptr_t*", FFI::addr($wcx[8]))[0]  = $pDefWndProc;
            $ffi->cast("intptr_t*", FFI::addr($wcx[24]))[0] = $hInst;
            $ffi->cast("intptr_t*", FFI::addr($wcx[40]))[0] = $hArrow;
            $ffi->cast("intptr_t*", FFI::addr($wcx[48]))[0] = $hBgBrush;
            $ffi->cast("intptr_t*", FFI::addr($wcx[64]))[0] = $cPtr;
            $ffi->CbordExec('RegisterClassExA(' . $wcxPtr . ')');
            $this->classRegistered = true;
        }

        $this->hCodeWin = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "AVIS_VB_CODE_WIN", "[ CVBPHP CODE EDITOR ]", 0x10CF0000, 180, 110, 860, 560, ' . $hwnd . ', 0, ' . $hInst . ', 0)'
        );

        $this->hSaveBtn = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", "Save Code && Build App", 0x50000000, 14, 12, 185, 28, ' . $this->hCodeWin . ', 901, ' . $hInst . ', 0)'
        );
        $this->hFormatBtn = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", "Format PHP", 0x50000000, 207, 12, 110, 28, ' . $this->hCodeWin . ', 904, ' . $hInst . ', 0)'
        );
        $this->hCloseBtn = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", "Close Code Window", 0x50000000, 325, 12, 155, 28, ' . $this->hCodeWin . ', 902, ' . $hInst . ', 0)'
        );

        $this->hFileCombo = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "COMBOBOX", "", 0x50200003, 492, 14, 338, 240, ' . $this->hCodeWin . ', 906, ' . $hInst . ', 0)'
        );

        $this->editor->create($this->hCodeWin, 14, 48, 816, 460, 903);

        if (class_exists('AvisThemeRunner')) {
            $this->codeTheme = new AvisThemeRunner($this->st->win);
            $codeControls = [
                ['name' => 'btnCodeSave',   'class' => 'BUTTON',   'text' => 'Save Code & Build App', 'style' => [0x50000000], 'x' => 14,  'y' => 12, 'width' => 185, 'height' => 28],
                ['name' => 'btnCodeFormat', 'class' => 'BUTTON',   'text' => 'Format PHP',            'style' => [0x50000000], 'x' => 207, 'y' => 12, 'width' => 110, 'height' => 28],
                ['name' => 'btnCodeClose',  'class' => 'BUTTON',   'text' => 'Close Code Window',     'style' => [0x50000000], 'x' => 325, 'y' => 12, 'width' => 155, 'height' => 28],
                ['name' => 'cmbCodeFiles',  'class' => 'COMBOBOX', 'text' => '',                      'style' => [0x50200003], 'x' => 492, 'y' => 14, 'width' => 338, 'height' => 240],
            ];
            $codeHandles = [
                'btnCodeSave'   => $this->hSaveBtn,
                'btnCodeFormat' => $this->hFormatBtn,
                'btnCodeClose'  => $this->hCloseBtn,
                'cmbCodeFiles'  => $this->hFileCombo,
            ];
            $this->codeTheme->applyBlackglassGold($this->hCodeWin, $codeControls, $codeHandles);
        }
    }
}
