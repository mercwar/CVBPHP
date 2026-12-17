<?php
class AvisDesignerShell {
    private AvisDesignerState $st;
    private AvisDesignerIO $io;
    private ?AvisDesignerCanvas $canvas = null;

    private int $lastWinW = 0;
    private int $lastWinH = 0;
    private string $lastSavedWinSig = '';

    private array $treePaths = array();
    private int $lastTreeSel = 0;
    private string $selectedTag = '';
    private bool $wasLmbDown = false;
    private float $lastTreeClickTime = 0.0;
    private int $lastTreeClickItem = 0;

    public function __construct(AvisDesignerState $st, AvisDesignerIO $io, ?AvisDesignerCanvas $canvas = null) {
        $this->st     = $st;
        $this->io     = $io;
        $this->canvas = $canvas;
    }

    public function layout(bool $force = false): void {
        $ffi  = $this->st->win->ffi;
        $hwnd = $this->st->win->hwnd;
        if ($hwnd <= 0) return;

        $rc    = $ffi->new('uint8_t[16]');
        $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $ffi->CbordExec("GetClientRect($hwnd, $rcPtr)");

        $cw = (int)$ffi->cast('int32_t*', FFI::addr($rc[8]))[0];
        $ch = (int)$ffi->cast('int32_t*', FFI::addr($rc[12]))[0];
        if ($cw <= 0 || $ch <= 0) return;
        if (!$force && $cw === $this->lastWinW && $ch === $this->lastWinH) return;

        $this->lastWinW = $cw;
        $this->lastWinH = $ch;

        $oldCanvasX = $this->st->canvasX;
        $oldCanvasY = $this->st->canvasY;

        $pad     = 12;
        $topY    = 54;
        $statusH = 24;
        $statusY = max(240, $ch - $statusH - 8);
        $statusW = max(320, $cw - ($pad * 2));
        $panelH  = max(220, $statusY - $topY - 8);

        $leftW   = 190;
        $propsW  = 250;
        $propsX  = max(460, $cw - $propsW - $pad);

        $canvasX = $pad + $leftW + 12;
        $canvasY = $topY + 10;
        $canvasW = max(240, $propsX - $canvasX - 12);
        $canvasH = max(200, $statusY - $canvasY - 8);

        $this->st->canvasX = $canvasX;
        $this->st->canvasY = $canvasY;
        $this->st->canvasW = $canvasW;
        $this->st->canvasH = $canvasH;

        $move = function(string $key, int $x, int $y, int $w, int $h) use ($ffi): void {
            $hCtrl = $this->st->ctrls->get($key);
            if ($hCtrl > 0) {
                $ffi->CbordExec("SetWindowPos($hCtrl, 0, $x, $y, $w, $h, 0x0010)");
            }
        };

        $move('grpToolbox', $pad, $topY, $leftW, $panelH);
        foreach (array('toolButton', 'toolTextBox', 'toolLabel', 'toolCheckBox', 'toolComboBox', 'toolListBox', 'toolProgress') as $idx => $tKey) {
            $move($tKey, $pad + 12, $topY + 26 + ($idx * 36), $leftW - 24, 30);
        }

        $treeLabelY = $topY + 282;
        $move('lblProjTree', $pad + 12, $treeLabelY, $leftW - 24, 20);
        $move('projectTree', $pad + 12, $treeLabelY + 22, $leftW - 24, max(100, $panelH - 314));
        $move('formCanvas',  $canvasX, $canvasY, $canvasW, $canvasH);
        $move('grpProps',    $propsX, $topY, $propsW, $panelH);

        $editW = $propsW - 92;
        $propRows = array(
            array('lblName', 'propName', $topY + 30,  $topY + 28),
            array('lblText', 'propText', $topY + 62,  $topY + 60),
            array('lblX',    'propX',    $topY + 94,  $topY + 92),
            array('lblY',    'propY',    $topY + 126, $topY + 124),
            array('lblW',    'propW',    $topY + 158, $topY + 156),
            array('lblH',    'propH',    $topY + 190, $topY + 188),
        );
        foreach ($propRows as $row) {
            $move($row[0], $propsX + 12, $row[2], 64, 22);
            $move($row[1], $propsX + 80, $row[3], $editW, 24);
        }
        $move('btnApplyProps', $propsX + 12, $topY + 228, $propsW - 24, 30);
        $move('statusLabel',   $pad, $statusY, $statusW, $statusH);

        $dx = $canvasX - $oldCanvasX;
        $dy = $canvasY - $oldCanvasY;
        if (!empty($this->st->controlIds)) {
            foreach ($this->st->controlIds as $cid) {
                $rec = $this->st->getRecord($cid);
                if (!$rec) continue;
                $rec['x'] += $dx;
                $rec['y'] += $dy;

                $maxDrawX = $canvasX + $canvasW - 24;
                $maxDrawY = $canvasY + $canvasH - 22;
                $drawX    = max($canvasX + 2, min((int)$rec['x'], $maxDrawX));
                $drawY    = max($canvasY + 2, min((int)$rec['y'], $maxDrawY));
                $drawW    = max(16, min((int)$rec['w'], ($canvasX + $canvasW) - $drawX - 4));
                $drawH    = max(16, min((int)$rec['h'], ($canvasY + $canvasH) - $drawY - 4));

                $ffi->CbordExec("SetWindowPos({$rec['hwnd']}, 1, $drawX, $drawY, $drawW, $drawH, 0x0010)");
                $this->st->putRecord($cid, $rec);
            }
        }

        $ffi->CbordExec("InvalidateRect($hwnd, 0, 1)");
        if ($this->canvas !== null) {
            $this->canvas->paintOverlay();
        }
    }

    public function updateWindowTitle(): void {
        $hwnd = $this->st->win->hwnd;
        if ($hwnd <= 0) return;
        $title = 'CVBPHP STUDIO - ' . $this->st->formName . '.avis';
        $esc   = str_replace(array('\\', '"'), array('\\\\', '\"'), $title);
        $this->st->win->ffi->CbordExec("SetWindowTextA($hwnd, \"$esc\")");
    }

    public function restoreSession(AvisDesignerCodeWin $codeWin): void {
        $lastProj = preg_replace('/\.avis$/i', '', trim($this->st->regGet('LastProject', '')));
        if ($lastProj !== '') {
            $this->st->setCtrlText('txtProjectDir', $lastProj . '.avis');
        }

        $hwnd = $this->st->win->hwnd;
        if ($hwnd > 0) {
            $ffi       = $this->st->win->ffi;
            $savedRect = $this->st->regGet('MainWinRect', '');
            $isMax     = $this->st->regGet('MainWinMax', '0');

            $curStyle  = (int)$ffi->CbordExec("GetWindowLongPtrA($hwnd, -16)");
            $wantStyle = $curStyle | 0x00CF0000;
            $ffi->CbordExec("SetWindowLongPtrA($hwnd, -16, $wantStyle)");

            $wa    = $ffi->new('int32_t[4]');
            $waPtr = (int)$ffi->cast('intptr_t', FFI::addr($wa))->cdata;
            $ffi->CbordExec("SystemParametersInfoA(48, 0, $waPtr, 0)");
            $scrW = max(1024, (int)($wa[2] - $wa[0]));
            $scrH = max(720,  (int)($wa[3] - $wa[1]));

            if ($savedRect !== '') {
                $p = array_map('intval', explode(',', $savedRect));
                if (count($p) === 4 && $p[2] > 300 && $p[3] > 200) {
                    $w = min($p[2], $scrW);
                    $h = min($p[3], $scrH);
                    $x = max((int)$wa[0], min($p[0], (int)$wa[2] - $w));
                    $y = max((int)$wa[1], min($p[1], (int)$wa[3] - $h));
                    $ffi->CbordExec("SetWindowPos($hwnd, 0, $x, $y, $w, $h, 0x0034)");
                }
            }
            $ffi->CbordExec("ShowWindow($hwnd, " . ($isMax === '1' ? 3 : 1) . ")");
            $this->layout(true);
        }

        $codeWin->syncProjectFolder();
        $this->updateWindowTitle();
        $this->io->loadDesign();
        if ($this->canvas !== null) {
            $this->canvas->paintOverlay();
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
        $w = (int)($rc[2] - $rc[0]);
        $h = (int)($rc[3] - $rc[1]);
        if ($w < 300 || $h < 200) return;

        $sig = "{$isMax}|{$rc[0]},{$rc[1]},{$w},{$h}";
        if ($sig === $this->lastSavedWinSig) return;
        $this->lastSavedWinSig = $sig;

        $this->st->regSet('MainWinMax', $isMax);
        if ($isMax === '0') {
            $this->st->regSet('MainWinRect', "{$rc[0]},{$rc[1]},{$w},{$h}");
        }
    }

    public function deleteSelectedTreeItem(): bool {
        $tag = $this->selectedTag;
        if ($tag === '' || str_starts_with($tag, 'PROJECT:')) {
            return false;
        }
        if (str_starts_with($tag, 'DIR:')) {
            $dirPath = substr($tag, 4);
            if (!is_dir($dirPath)) return false;
            $name    = basename($dirPath);
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Delete folder [' . addslashes($name) . '] and all files inside it?", "Confirm Delete Folder", 36)'
            );
            if ($confirm === 6) {
                $this->removeDirTree($dirPath);
                $this->refreshTree();
                $this->st->setStatus("Deleted folder -> {$name}");
            }
            return true;
        }
        if (file_exists($tag) && is_file($tag)) {
            $name    = basename($tag);
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Delete file ' . addslashes($name) . '?", "Confirm Delete File", 36)'
            );
            if ($confirm === 6) {
                @unlink($tag);
                $this->refreshTree();
                $this->st->setStatus("Deleted file -> {$name}");
            }
            return true;
        }
        return false;
    }

    private function removeDirTree(string $dirPath): void {
        if (!is_dir($dirPath)) return;
        $sep = DIRECTORY_SEPARATOR;
        foreach (scandir($dirPath) ?: array() as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $full = $dirPath . $sep . $entry;
            if (is_dir($full)) {
                $this->removeDirTree($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dirPath);
    }

    public function refreshTree(): void {
        $hTree = $this->st->ctrls->get('projectTree');
if ($hTree <= 0) return;
$ffi = $this->st->win->ffi;
$curStyle = (int)$ffi->CbordExec("GetWindowLongPtrA($hTree, -16)");
$ffi->CbordExec("SetWindowLongPtrA($hTree, -16, " . ($curStyle | 0x0010) . ")");
$ffi->CbordExec("SendMessageA($hTree, 4381, 0, 1577236)");
$ffi->CbordExec("SendMessageA($hTree, 4382, 0, 11132920)");
$ffi->CbordExec("SendMessageA($hTree, 4353, 0, -65536)");
$this->treePaths   = array();
$this->lastTreeSel = 0;
$this->selectedTag = '';
$sep         = DIRECTORY_SEPARATOR;
$dir         = rtrim($this->st->projectDir, '\/');
$projectsDir = dirname($dir);
$hProjRoot = $this->insertTreeNode($hTree, 0, 'Projects', '');
if (is_dir($projectsDir)) {
$folders = scandir($projectsDir) ?: array();
sort($folders);
foreach ($folders as $f) {
if ($f === '.' || $f === '..' || !is_dir($projectsDir . $sep . $f)) continue;
$label = (strcasecmp($f, $this->st->formName) === 0) ? "{$f} *" : $f;
$this->insertTreeNode($hTree, $hProjRoot, $label, 'PROJECT:' . $f);
}
}
$ffi->CbordExec("SendMessageA($hTree, 4354, 2, $hProjRoot)");
$hAppRoot = $this->insertTreeNode($hTree, 0, $this->st->formName, '');
$this->populateTreeDir($hTree, $hAppRoot, $dir);
$ffi->CbordExec("SendMessageA($hTree, 4354, 2, $hAppRoot)");
}
private function populateTreeDir(int $hTree, int $hParent, string $dirPath): void {
if (!is_dir($dirPath)) return;
$entries = scandir($dirPath) ?: array();
sort($entries);
$sep = DIRECTORY_SEPARATOR;
foreach ($entries as $e) {
if ($e === '.' || $e === '..') continue;
$full = $dirPath . $sep . $e;
if (is_dir($full)) {
$hSub = $this->insertTreeNode($hTree, $hParent, "[{$e}]", 'DIR:' . $full);
$this->populateTreeDir($hTree, $hSub, $full);
} elseif (is_file($full)) {
$this->insertTreeNode($hTree, $hParent, $e, realpath($full) ?: $full);
}
}
}
private function insertTreeNode(int $hTree, int $hParent, string $label, string $tag): int {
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
$hItem = (int)$ffi->CbordExec("SendMessageA($hTree, 4352, 0, $tvisPtr)");
if ($hItem > 0 && $tag !== '') {
$this->treePaths[$hItem] = $tag;
}
return $hItem;
}
public function pollTree(AvisDesignerCodeWin $codeWin): void {
$hTree = $this->st->ctrls->get('projectTree');
if ($hTree <= 0) return;
$ffi = $this->st->win->ffi;
$sel = (int)$ffi->CbordExec("SendMessageA($hTree, 4362, 9, 0)");
if ($sel > 0 && $sel !== $this->lastTreeSel) {
$this->lastTreeSel = $sel;
$this->selectedTag = $this->treePaths[$sel] ?? '';
}
$down = (((int)$ffi->CbordExec('GetAsyncKeyState(1)') & 0x8000) !== 0);
$rel  = (!$down && $this->wasLmbDown);
$this->wasLmbDown = $down;
if (!$rel || $sel <= 0) return;
$now = microtime(true);
if ($sel === $this->lastTreeClickItem && ($now - $this->lastTreeClickTime) <= 0.50) {
$this->lastTreeClickItem = 0;
if (str_starts_with($this->selectedTag, 'PROJECT:')) {
$proj = substr($this->selectedTag, 8);
$this->st->setCtrlText('txtProjectDir', $proj . '.avis');
$codeWin->syncProjectFolder();
$this->updateWindowTitle();
$this->st->regSet('LastProject', $proj);
$this->io->loadDesign();
$this->refreshTree();
if ($this->canvas !== null) {
$this->canvas->paintOverlay();
}
} elseif (file_exists($this->selectedTag) && is_file($this->selectedTag)) {
$codeWin->openFile($this->selectedTag);
}
} else {
$this->lastTreeClickItem = $sel;
$this->lastTreeClickTime = $now;
}
}
}