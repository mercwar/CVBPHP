<?php
require_once __DIR__ . '\designer_scintilla.php';
require_once __DIR__ . '\designer_codetree.php';

class AvisDesignerCodeWin {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private AvisDesignerScintilla $editor;
    private AvisDesignerCodeTree $tree;
    private ?AvisThemeRunner $codeTheme = null;

    private int $hCodeWin = 0;
    private int $hSaveBtn = 0;
    private int $hFormatBtn = 0;
    private int $hCloseBtn = 0;
    private int $lastClientW = 0;
    private int $lastClientH = 0;
    private bool $classRegistered = false;
    private bool $saveDown = false;
    private bool $formatDown = false;
    private bool $closeDown = false;
    private string $activeFilePath = '';

    private const TREE_W = 230;
    private const TOP_Y  = 48;
    private const PAD    = 12;

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io) {
        $this->st     = $st;
        $this->io     = $io;
        $this->editor = new AvisDesignerScintilla($st);
        $this->tree   = new AvisDesignerCodeTree($st);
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

        $this->layoutInnerCanvas(true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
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

        $this->layoutInnerCanvas(true);
        $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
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

    private function layoutInnerCanvas(bool $force = false): void {
        if ($this->hCodeWin <= 0) return;
        $ffi = $this->st->win->ffi;

        $rc    = $ffi->new('uint8_t[16]');
        $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $ffi->CbordExec('GetClientRect(' . $this->hCodeWin . ', ' . $rcPtr . ')');

        $cw = (int)$ffi->cast('int32_t*', FFI::addr($rc[8]))[0];
        $ch = (int)$ffi->cast('int32_t*', FFI::addr($rc[12]))[0];
        if ($cw <= 0 || $ch <= 0) return;
        if (!$force && $cw === $this->lastClientW && $ch === $this->lastClientH) return;

        $this->lastClientW = $cw;
        $this->lastClientH = $ch;

        $innerH  = max(120, $ch - self::TOP_Y - self::PAD);
        $treeW   = self::TREE_W;
        $editorX = self::PAD + $treeW + 8;
        $editorW = max(200, $cw - $editorX - self::PAD);

        $this->tree->resize(self::PAD, self::TOP_Y, $treeW, $innerH);

        if ($this->editor->hwnd > 0) {
            $ffi->CbordExec(
                'SetWindowPos(' . $this->editor->hwnd . ', 0, ' . $editorX . ', ' . self::TOP_Y . ', ' . $editorW . ', ' . $innerH . ', 20)'
            );
        }
    }

    public function tick(): void {
        if ($this->hCodeWin <= 0) return;
        $ffi = $this->st->win->ffi;

        if ($ffi->CbordExec('IsWindow(' . $this->hCodeWin . ')') <= 0) {
            $this->hCodeWin     = 0;
            $this->lastClientW  = 0;
            $this->lastClientH  = 0;
            $this->editor->hwnd = 0;
            $this->codeTheme    = null;
            $this->tree->reset();
            return;
        }

        $this->layoutInnerCanvas(false);

        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay();
        }

        $picked = $this->tree->pollSelection();
        if ($picked !== '' && file_exists($picked) && strcasecmp($picked, $this->activeFilePath) !== 0) {
            $this->openFile($picked);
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
                $this->tree->refresh($this->st->projectDir, $this->st->formName, $this->activeFilePath);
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
                $this->hCodeWin  = 0;
                $this->codeTheme = null;
                $this->tree->reset();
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
'CreateWindowExA(0, "AVIS_VB_CODE_WIN", "[ CVBPHP CODE EDITOR ]", 0x10CF0000, 140, 80, 980, 620, ' . $hwnd . ', 0, ' . $hInst . ', 0)'
);
$this->hSaveBtn = (int)$ffi->CbordExec(
'CreateWindowExA(0, "BUTTON", "Save Code && Build App", 0x50000000, 12, 12, 185, 28, ' . $this->hCodeWin . ', 901, ' . $hInst . ', 0)'
);
$this->hFormatBtn = (int)$ffi->CbordExec(
'CreateWindowExA(0, "BUTTON", "Format PHP", 0x50000000, 205, 12, 110, 28, ' . $this->hCodeWin . ', 904, ' . $hInst . ', 0)'
);
$this->hCloseBtn = (int)$ffi->CbordExec(
'CreateWindowExA(0, "BUTTON", "Close Code Window", 0x50000000, 323, 12, 155, 28, ' . $this->hCodeWin . ', 902, ' . $hInst . ', 0)'
);
$this->tree->create($this->hCodeWin, 12, 48, 230, 520, 905);
$this->editor->create($this->hCodeWin, 250, 48, 700, 520, 903);
$this->layoutInnerCanvas(true);
if (class_exists('AvisThemeRunner')) {
$this->codeTheme = new AvisThemeRunner($this->st->win);
$codeControls = [
['name' => 'btnCodeSave',   'class' => 'BUTTON', 'text' => 'Save Code & Build App', 'style' => [0x50000000], 'x' => 12,  'y' => 12, 'width' => 185, 'height' => 28],
['name' => 'btnCodeFormat', 'class' => 'BUTTON', 'text' => 'Format PHP',            'style' => [0x50000000], 'x' => 205, 'y' => 12, 'width' => 110, 'height' => 28],
['name' => 'btnCodeClose',  'class' => 'BUTTON', 'text' => 'Close Code Window',     'style' => [0x50000000], 'x' => 323, 'y' => 12, 'width' => 155, 'height' => 28],
];
$codeHandles = [
'btnCodeSave'   => $this->hSaveBtn,
'btnCodeFormat' => $this->hFormatBtn,
'btnCodeClose'  => $this->hCloseBtn,
];
$this->codeTheme->applyBlackglassGold($this->hCodeWin, $codeControls, $codeHandles);
}
}
}