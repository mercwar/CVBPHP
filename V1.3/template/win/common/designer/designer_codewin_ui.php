<?php
class AvisDesignerCodeWinUI {
    private AvisDesignerState $st;
    private ?AvisThemeRunner $codeTheme = null;

    public int $hCodeWin = 0;
    public int $hSaveBtn = 0;
    public int $hFormatBtn = 0;
    public int $hCloseBtn = 0;
    public int $hFuncGroup = 0;

    private int $lastClientW = 0;
    private int $lastClientH = 0;
    private bool $classRegistered = false;
    private string $lastSavedWinSig = '';

    public const TREE_W = 240;
    public const FUNC_W = 240;
    public const TOP_Y  = 48;
    public const PAD    = 12;

    public function __construct(AvisDesignerState $st) {
        $this->st = $st;
    }

    public function ensureWindow(AvisDesignerCodeTree $tree, AvisDesignerScintilla $editor, AvisDesignerCodeFuncs $funcs): void {
        if ($this->hCodeWin > 0 && $this->st->win->ffi->CbordExec('IsWindow(' . $this->hCodeWin . ')') > 0) {
            $this->restoreBounds();
            return;
        }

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
            'CreateWindowExA(0, "AVIS_VB_CODE_WIN", "[ CVBPHP CODE EDITOR ]", 0x10CF0000, 80, 50, 1280, 780, ' . $hwnd . ', 0, ' . $hInst . ', 0)'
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
        $this->hFuncGroup = (int)$ffi->CbordExec(
            'CreateWindowExA(0, "BUTTON", " Functions ", 0x50000007, 1020, 46, 240, 520, ' . $this->hCodeWin . ', 906, ' . $hInst . ', 0)'
        );

        $tree->create($this->hCodeWin, self::PAD, self::TOP_Y, self::TREE_W, 520, 905);
        $editor->create($this->hCodeWin, 260, self::TOP_Y, 740, 520, 903);
        $funcs->create($this->hCodeWin, 1030, self::TOP_Y + 20, self::FUNC_W - 20, 490, 907);

        $this->restoreBounds();
        $this->layoutInnerCanvas($tree, $editor, $funcs, true);

        if (class_exists('AvisThemeRunner')) {
            $this->codeTheme = new AvisThemeRunner($this->st->win);
            $codeControls = [
                ['name' => 'btnCodeSave',   'class' => 'BUTTON', 'text' => 'Save Code & Build App', 'style' => [0x50000000], 'x' => 12,   'y' => 12, 'width' => 185, 'height' => 28],
                ['name' => 'btnCodeFormat', 'class' => 'BUTTON', 'text' => 'Format PHP',            'style' => [0x50000000], 'x' => 205,  'y' => 12, 'width' => 110, 'height' => 28],
                ['name' => 'btnCodeClose',  'class' => 'BUTTON', 'text' => 'Close Code Window',     'style' => [0x50000000], 'x' => 323,  'y' => 12, 'width' => 155, 'height' => 28],
                ['name' => 'grpCodeFuncs',  'class' => 'BUTTON', 'text' => ' Functions ',           'style' =>  [7], 'x' => 1020, 'y' => 46, 'width' => 240, 'height' => 520],
            ];
            $codeHandles = [
                'btnCodeSave'   => $this->hSaveBtn,
                'btnCodeFormat' => $this->hFormatBtn,
                'btnCodeClose'  => $this->hCloseBtn,
                'grpCodeFuncs'  => $this->hFuncGroup,
            ];
            $this->codeTheme->applyBlackglassGold($this->hCodeWin, $codeControls, $codeHandles);
        }
    }

    public function restoreBounds(): void {
        if ($this->hCodeWin <= 0) return;
        $ffi       = $this->st->win->ffi;
        $savedRect = $this->st->regGet('CodeWinRect', '');
        $isMax     = $this->st->regGet('CodeWinMax', '1');

        if ($savedRect !== '') {
            $parts = array_map('intval', explode(',', $savedRect));
            if (count($parts) === 4 && $parts[2] > 320 && $parts[3] > 220) {
                $ffi->CbordExec("SetWindowPos({$this->hCodeWin}, 0, {$parts[0]}, {$parts[1]}, {$parts[2]}, {$parts[3]}, 4)");
            }
        }
        $ffi->CbordExec('ShowWindow(' . $this->hCodeWin . ', ' . ($isMax === '1' ? 3 : 1) . ')');
    }

    public function trackBounds(): void {
        if ($this->hCodeWin <= 0 || $this->st->regFfi === null) return;
        $ffi   = $this->st->win->ffi;
        $isMax = ((int)$ffi->CbordExec("IsZoomed({$this->hCodeWin})") !== 0) ? '1' : '0';

        $rc    = $ffi->new('int32_t[4]');
        $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $ffi->CbordExec("GetWindowRect({$this->hCodeWin}, $rcPtr)");
        $x = (int)$rc[0];
        $y = (int)$rc[1];
        $w = (int)($rc[2] - $rc[0]);
        $h = (int)($rc[3] - $rc[1]);

        if ($w < 320 || $h < 220) return;

        $sig = "{$isMax}|{$x},{$y},{$w},{$h}";
        if ($sig === $this->lastSavedWinSig) return;
        $this->lastSavedWinSig = $sig;

        $this->st->regSet('CodeWinMax', $isMax);
        if ($isMax === '0') {
            $this->st->regSet('CodeWinRect', "{$x},{$y},{$w},{$h}");
        }
    }

    public function layoutInnerCanvas(
        AvisDesignerCodeTree $tree,
        AvisDesignerScintilla $editor,
        AvisDesignerCodeFuncs $funcs,
        bool $force = false
    ): void {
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

        $innerH  = max(140, $ch - self::TOP_Y - self::PAD);
        $funcX   = max(520, $cw - self::FUNC_W - self::PAD);
        $editorX = self::PAD + self::TREE_W + 8;
        $editorW = max(220, $funcX - $editorX - 8);

        // Left: File Tree
        $tree->resize(self::PAD, self::TOP_Y, self::TREE_W, $innerH);

        // Center: Scintilla Code Editor
        if ($editor->hwnd > 0) {
            $ffi->CbordExec('SetWindowPos(' . $editor->hwnd . ', 0, ' . $editorX . ', ' . self::TOP_Y . ', ' . $editorW . ', ' . $innerH . ', 20)');
        }

        // Right: Functions Group Frame + Function ListBox
        if ($this->hFuncGroup > 0) {
            $ffi->CbordExec('SetWindowPos(' . $this->hFuncGroup . ', 0, ' . $funcX . ', ' . (self::TOP_Y - 4) . ', ' . self::FUNC_W . ', ' . ($innerH + 4) . ', 20)');
        }
        $funcs->resize($funcX + 10, self::TOP_Y + 18, self::FUNC_W - 20, max(100, $innerH - 26));

        $ffi->CbordExec('InvalidateRect(' . $this->hCodeWin . ', 0, 1)');
    }

    public function activateAndPaint(string $title, int $editorHwnd): void {
        $ffi = $this->st->win->ffi;
        $esc = addslashes($title);
        $ffi->CbordExec('SetWindowTextA(' . $this->hCodeWin . ', "' . $esc . '")');
        $ffi->CbordExec('SetForegroundWindow(' . $this->hCodeWin . ')');
        if ($editorHwnd > 0) {
            $ffi->CbordExec('SetFocus(' . $editorHwnd . ')');
        }
        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay(true);
        }
    }

    public function paintOverlay(): void {
        if ($this->codeTheme !== null) {
            $this->codeTheme->paintOverlay();
        }
    }

    public function closeAndReset(
        AvisDesignerCodeTree $tree,
        AvisDesignerScintilla $editor,
        AvisDesignerCodeFuncs $funcs,
        bool $destroy = false
    ): void {
        if ($destroy && $this->hCodeWin > 0) {
            $this->st->win->ffi->CbordExec('DestroyWindow(' . $this->hCodeWin . ')');
        }
        $this->hCodeWin        = 0;
        $this->hFuncGroup      = 0;
        $this->lastClientW     = 0;
        $this->lastClientH     = 0;
        $this->lastSavedWinSig = '';
        $this->codeTheme       = null;
        $editor->hwnd          = 0;
        $tree->reset();
        $funcs->reset();
    }
}
