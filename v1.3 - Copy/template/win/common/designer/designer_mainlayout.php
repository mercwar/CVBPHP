<?php
class AvisDesignerMainLayout {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private AvisDesignerCodeWin $codeWin;

    private int $lastWinW = 0;
    private int $lastWinH = 0;
    private string $lastSavedWinSig = '';

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io, AvisDesignerCodeWin $codeWin) {
        $this->st      = $st;
        $this->io      = $io;
        $this->codeWin = $codeWin;
    }
    public function restoreSession(): void {
        $lastProj = preg_replace('/\.avis$/i', '', trim($this->st->regGet('LastProject', '')));
        if ($lastProj !== '') {
            $this->st->setCtrlText('txtProjectDir', $lastProj . '.avis');
        }

        $hwnd = $this->st->win->hwnd;
        if ($hwnd > 0) {
            $ffi       = $this->st->win->ffi;
            $savedRect = $this->st->regGet('MainWinRect', '');
            $isMax     = $this->st->regGet('MainWinMax', '0');

            if ($savedRect !== '') {
                $parts = array_map('intval', explode(',', $savedRect));
                if (count($parts) === 4 && $parts[2] > 300 && $parts[3] > 200) {
                    $ffi->CbordExec("SetWindowPos($hwnd, 0, {$parts[0]}, {$parts[1]}, {$parts[2]}, {$parts[3]}, 20)");
                }
            }

            // Show window first so GetClientRect returns valid dimensions for layout(true)
            $ffi->CbordExec('ShowWindow(' . $hwnd . ', ' . ($isMax === '1' ? 3 : 1) . ')');
            $this->layout(true);
        }

        $this->codeWin->syncProjectFolder();
        $jsonFile   = $this->st->projectDir . '\\' . $this->st->formName . '.json';
        $designFile = $this->st->projectDir . '\\' . $this->st->formName . '.design.json';
        if (file_exists($jsonFile) || file_exists($designFile)) {
            $this->io->loadDesign();
        }

    }



    public function trackBounds(): void {
        $hwnd = $this->st->win->hwnd;
        if ($hwnd <= 0 || $this->st->regFfi === null) return;
        $ffi   = $this->st->win->ffi;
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

    public function layout(bool $force = false): void {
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
}
