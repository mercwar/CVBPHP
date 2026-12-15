<?php
foreach (glob(__DIR__ . '/mods/*.php') ?: [] as $__mod) {
    require_once $__mod;
}

function addWin32String(AvisFormContext $ctx, int $hwnd, int $msg, string $text): void {
    if ($hwnd <= 0) return;
    $len = strlen($text) + 1;
    $buf = $ctx->win->ffi->new("char[$len]");
    FFI::memcpy($buf, $text . "\0", $len);
    $ptr = (int)$ctx->win->ffi->cast('intptr_t', FFI::addr($buf))->cdata;
    $ctx->exec('SendMessageA(' . $hwnd . ', ' . $msg . ', 0, ' . $ptr . ')');
}

function setProgressPos(AvisFormContext $ctx, int $pos): void {
    $pos = max(0, min(100, $pos));
    $ctx->vars['progPos'] = $pos;
    $hProg = $ctx->ctrls->get('msctls_progress32_1007');
    if ($hProg > 0) {
        $ctx->exec('SendMessageA(' . $hProg . ', 1026, ' . $pos . ', 0)');
        // PBM_SETPOS
    }
}

function Form_Load(AvisFormContext $ctx): void {
    // Label the 4 command buttons for clear interactive testing
    $ctx->setText('button_1001', 'Add Text -> Lists');
    $ctx->setText('button_1008', 'Progress +25%');
    $ctx->setText('button_1009', 'Reset Controls');
    $ctx->setText('button_1010', 'Show Summary');
    // Populate ComboBox (CB_ADDSTRING = 323, CB_SETCURSEL = 334)
    $hCombo = $ctx->ctrls->get('combobox_1005');
    if ($hCombo > 0) {
        $ctx->exec('SendMessageA(' . $hCombo . ', 331, 0, 0)');
        // CB_RESETCONTENT
        foreach (['Option Alpha', 'Option Beta', 'Option Gamma'] as $item) {
            addWin32String($ctx, $hCombo, 323, $item);
        }
        $ctx->exec('SendMessageA(' . $hCombo . ', 334, 0, 0)');
    }
    // Populate ListBox (LB_ADDSTRING = 384, LB_SETCURSEL = 390)
    $hList = $ctx->ctrls->get('listbox_1006');
    if ($hList > 0) {
        $ctx->exec('SendMessageA(' . $hList . ', 388, 0, 0)');
        // LB_RESETCONTENT
        foreach (['Item One', 'Item Two', 'Item Three'] as $item) {
            addWin32String($ctx, $hList, 384, $item);
        }
        $ctx->exec('SendMessageA(' . $hList . ', 390, 0, 0)');
    }
    // Init ProgressBar 0..100 (PBM_SETRANGE32 = 1030)
    $hProg = $ctx->ctrls->get('msctls_progress32_1007');
    if ($hProg > 0) {
        $ctx->exec('SendMessageA(' . $hProg . ', 1030, 0, 100)');
    }
    setProgressPos($ctx, 25);
    $ctx->setText('static_1003', 'Form_Load ready! Test buttons & controls.');
}

function Form_Resize(AvisFormContext $ctx): void {
    $w = $ctx->vars['clientWidth'] ?? 0;
    $h = $ctx->vars['clientHeight'] ?? 0;
    $ctx->setText('static_1003', 'Form_Resize: ' . $w . ' x ' . $h);
}

function Form_Paint(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'Form_Paint fired!');
}

function Form_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'Form_KeyDown: VK ' . $vk);
}

function Form_Tick(AvisFormContext $ctx): void {
    $n = ($ctx->vars['ticks'] ?? 0) + 1;
    $ctx->vars['ticks'] = $n;
    if ($n % 120 === 0) {
        $ctx->setText('static_1003', 'Form_Tick heartbeat: ' . $n);
    }
}

function Form_Unload(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'Form_Unload firing...');
}

// ==========================================
// button_1001: Add edit_1002 text to ComboBox & ListBox
// ==========================================
function button_1001_Click(AvisFormContext $ctx): void {
    $txt = trim($ctx->getText('edit_1002'));
    if ($txt === '') {
        $txt = 'Entry #' . (($ctx->vars['entryCount'] ?? 0) + 1);
        $ctx->vars['entryCount'] = ($ctx->vars['entryCount'] ?? 0) + 1;
    }
    $hCombo = $ctx->ctrls->get('combobox_1005');
    $hList = $ctx->ctrls->get('listbox_1006');
    addWin32String($ctx, $hCombo, 323, $txt);
    addWin32String($ctx, $hList, 384, $txt);
    $ctx->setText('static_1003', 'button_1001_Click: Added "' . $txt . '" to lists!');
}

function button_1001_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1001_DblClick fired!');
}

function button_1001_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1001_GotFocus');
}

function button_1001_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1001_LostFocus');
}

function button_1001_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1001_MouseDown');
}

function button_1001_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1001_MouseUp');
}

function button_1001_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'button_1001_KeyDown: VK ' . $vk);
}

// ==========================================
// edit_1002: TextBox
// ==========================================
function edit_1002_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_Click');
}

function edit_1002_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_DblClick');
}

function edit_1002_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_GotFocus');
}

function edit_1002_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_LostFocus');
}

function edit_1002_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_MouseDown');
}

function edit_1002_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'edit_1002_MouseUp');
}

function edit_1002_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'edit_1002_KeyDown: VK ' . $vk);
}

function edit_1002_Change(AvisFormContext $ctx): void {
    $val = $ctx->getText('edit_1002');
    $ctx->setText('static_1003', 'edit_1002_Change: "' . $val . '"');
}

// ==========================================
// static_1003: Status Label
// ==========================================
function static_1003_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'static_1003_Click fired!');
}

function static_1003_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'static_1003_DblClick fired!');
}

function static_1003_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'static_1003_MouseDown');
}

function static_1003_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'static_1003_MouseUp');
}

// ==========================================
// button_1004: CheckBox (toggles progress bar max/min or logs state)
// ==========================================
function button_1004_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_Click (CheckBox)');
}

function button_1004_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_DblClick');
}

function button_1004_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_GotFocus');
}

function button_1004_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_LostFocus');
}

function button_1004_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_MouseDown');
}

function button_1004_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1004_MouseUp');
}

function button_1004_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'button_1004_KeyDown: VK ' . $vk);
}

function button_1004_Change(AvisFormContext $ctx): void {
    $hChk = $ctx->ctrls->get('button_1004');
    $chk = ($hChk > 0) ? (int)$ctx->exec('SendMessageA(' . $hChk . ', 240, 0, 0)') : 0;
    $ctx->setText('static_1003', 'button_1004_Change: checked=' . $chk);
}

// ==========================================
// combobox_1005: ComboBox
// ==========================================
function combobox_1005_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_Click');
}

function combobox_1005_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_DblClick');
}

function combobox_1005_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_GotFocus');
}

function combobox_1005_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_LostFocus');
}

function combobox_1005_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_MouseDown');
}

function combobox_1005_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_MouseUp');
}

function combobox_1005_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'combobox_1005_KeyDown: VK ' . $vk);
}

function combobox_1005_Change(AvisFormContext $ctx): void {
    $hCombo = $ctx->ctrls->get('combobox_1005');
    $idx = ($hCombo > 0) ? (int)$ctx->exec('SendMessageA(' . $hCombo . ', 327, 0, 0)') : -1;
    $ctx->setText('static_1003', 'combobox_1005_Change: index=' . $idx . ' (' . $ctx->getText('combobox_1005') . ')');
}

function combobox_1005_DropDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'combobox_1005_DropDown opened!');
}

// ==========================================
// listbox_1006: ListBox
// ==========================================
function listbox_1006_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_Click');
}

function listbox_1006_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_DblClick');
}

function listbox_1006_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_GotFocus');
}

function listbox_1006_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_LostFocus');
}

function listbox_1006_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_MouseDown');
}

function listbox_1006_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_MouseUp');
}

function listbox_1006_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'listbox_1006_KeyDown: VK ' . $vk);
}

function listbox_1006_Change(AvisFormContext $ctx): void {
    $hList = $ctx->ctrls->get('listbox_1006');
    $idx = ($hList > 0) ? (int)$ctx->exec('SendMessageA(' . $hList . ', 392, 0, 0)') : -1;
    // LB_GETCURSEL
    $ctx->setText('static_1003', 'listbox_1006_Change: selected row=' . $idx);
}

function listbox_1006_Scroll(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'listbox_1006_Scroll fired!');
}

// ==========================================
// msctls_progress32_1007: ProgressBar
// ==========================================
function msctls_progress32_1007_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'progress_1007_Click');
}

function msctls_progress32_1007_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'progress_1007_DblClick');
}

function msctls_progress32_1007_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'progress_1007_MouseDown');
}

function msctls_progress32_1007_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'progress_1007_MouseUp');
}

function msctls_progress32_1007_Change(AvisFormContext $ctx): void {
    $pos = $ctx->vars['progPos'] ?? 0;
    $ctx->setText('static_1003', 'progress_1007_Change: ' . $pos . '%');
}

// ==========================================
// button_1008: Advance ProgressBar +25%
// ==========================================
function button_1008_Click(AvisFormContext $ctx): void {
    $next = ($ctx->vars['progPos'] ?? 0) + 25;
    if ($next > 100) $next = 0;
    setProgressPos($ctx, $next);
    $ctx->setText('static_1003', 'button_1008_Click: ProgressBar -> ' . $next . '%');
}

function button_1008_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1008_DblClick');
}

function button_1008_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1008_GotFocus');
}

function button_1008_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1008_LostFocus');
}

function button_1008_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1008_MouseDown');
}

function button_1008_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1008_MouseUp');
}

function button_1008_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'button_1008_KeyDown: VK ' . $vk);
}

// ==========================================
// button_1009: Reset All Controls
// ==========================================
function button_1009_Click(AvisFormContext $ctx): void {
    $ctx->setText('edit_1002', '');
    $hChk = $ctx->ctrls->get('button_1004');
    if ($hChk > 0) {
        $ctx->exec('SendMessageA(' . $hChk . ', 241, 0, 0)');
        // BM_SETCHECK = BST_UNCHECKED
    }
    setProgressPos($ctx, 0);
    $ctx->setText('static_1003', 'button_1009_Click: All controls reset!');
}

function button_1009_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1009_DblClick');
}

function button_1009_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1009_GotFocus');
}

function button_1009_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1009_LostFocus');
}

function button_1009_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1009_MouseDown');
}

function button_1009_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1009_MouseUp');
}

function button_1009_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'button_1009_KeyDown: VK ' . $vk);
}

// ==========================================
// button_1010: Show Full Control State Summary
// ==========================================
function button_1010_Click(AvisFormContext $ctx): void {
    $txt = $ctx->getText('edit_1002');
    $combo = $ctx->getText('combobox_1005');
    $hChk = $ctx->ctrls->get('button_1004');
    $chk = ($hChk > 0) ? (int)$ctx->exec('SendMessageA(' . $hChk . ', 240, 0, 0)') : 0;
    $pos = $ctx->vars['progPos'] ?? 0;
    $summary = 'TextBox: ' . ($txt !== '' ? $txt : '(empty)')
    . ' | CheckBox: ' . ($chk === 1 ? 'Checked' : 'Unchecked')
    . ' | ComboBox: ' . $combo
    . ' | Progress: ' . $pos . '%';
    $ctx->setText('static_1003', $summary);
    $esc = str_replace('"', '"', $summary);
    $ctx->exec('MessageBoxA(0, "' . $esc . '", "CVBPHP Control Test Summary", 64)');
}

function button_1010_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1010_DblClick');
}

function button_1010_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1010_GotFocus');
}

function button_1010_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1010_LostFocus');
}

function button_1010_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1010_MouseDown');
}

function button_1010_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1003', 'button_1010_MouseUp');
}

function button_1010_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1003', 'button_1010_KeyDown: VK ' . $vk);
}

function edit_1001_Click(AvisFormContext $DLL): void {
}

function edit_1001_DblClick(AvisFormContext $DLL): void {
}

function edit_1001_GotFocus(AvisFormContext $DLL): void {
}

function edit_1001_LostFocus(AvisFormContext $DLL): void {
}

function edit_1001_MouseDown(AvisFormContext $DLL): void {
}

function edit_1001_MouseUp(AvisFormContext $DLL): void {
}

function edit_1001_KeyDown(AvisFormContext $DLL): void {
}

function edit_1001_Change(AvisFormContext $DLL): void {
}

function button_1002_Click(AvisFormContext $DLL): void {
}

function button_1002_DblClick(AvisFormContext $DLL): void {
}

function button_1002_GotFocus(AvisFormContext $DLL): void {
}

function button_1002_LostFocus(AvisFormContext $DLL): void {
}

function button_1002_MouseDown(AvisFormContext $DLL): void {
}

function button_1002_MouseUp(AvisFormContext $DLL): void {
}

function button_1002_KeyDown(AvisFormContext $DLL): void {
}

function listbox_1003_Click(AvisFormContext $DLL): void {
}

function listbox_1003_DblClick(AvisFormContext $DLL): void {
}

function listbox_1003_GotFocus(AvisFormContext $DLL): void {
}

function listbox_1003_LostFocus(AvisFormContext $DLL): void {
}

function listbox_1003_MouseDown(AvisFormContext $DLL): void {
}

function listbox_1003_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1003_KeyDown(AvisFormContext $DLL): void {
}

function listbox_1003_Change(AvisFormContext $DLL): void {
}

function listbox_1003_Scroll(AvisFormContext $DLL): void {
}

function button_1011_Click(AvisFormContext $DLL): void {
}

function button_1011_DblClick(AvisFormContext $DLL): void {
}

function button_1011_GotFocus(AvisFormContext $DLL): void {
}

function button_1011_LostFocus(AvisFormContext $DLL): void {
}

function button_1011_MouseDown(AvisFormContext $DLL): void {
}

function button_1011_MouseUp(AvisFormContext $DLL): void {
}

function button_1011_KeyDown(AvisFormContext $DLL): void {
}

function edit_1012_Click(AvisFormContext $DLL): void {
}

function edit_1012_DblClick(AvisFormContext $DLL): void {
}

function edit_1012_GotFocus(AvisFormContext $DLL): void {
}

function edit_1012_LostFocus(AvisFormContext $DLL): void {
}

function edit_1012_MouseDown(AvisFormContext $DLL): void {
}

function edit_1012_MouseUp(AvisFormContext $DLL): void {
}

function edit_1012_KeyDown(AvisFormContext $DLL): void {
}

function edit_1012_Change(AvisFormContext $DLL): void {
}

function static_1013_Click(AvisFormContext $DLL): void {
}

function static_1013_DblClick(AvisFormContext $DLL): void {
}

function static_1013_MouseDown(AvisFormContext $DLL): void {
}

function static_1013_MouseUp(AvisFormContext $DLL): void {
}

function button_1014_Click(AvisFormContext $DLL): void {
}

function button_1014_DblClick(AvisFormContext $DLL): void {
}

function button_1014_GotFocus(AvisFormContext $DLL): void {
}

function button_1014_LostFocus(AvisFormContext $DLL): void {
}

function button_1014_MouseDown(AvisFormContext $DLL): void {
}

function button_1014_MouseUp(AvisFormContext $DLL): void {
}

function button_1014_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1015_Click(AvisFormContext $DLL): void {
}

function combobox_1015_DblClick(AvisFormContext $DLL): void {
}

function combobox_1015_GotFocus(AvisFormContext $DLL): void {
}

function combobox_1015_LostFocus(AvisFormContext $DLL): void {
}

function combobox_1015_MouseDown(AvisFormContext $DLL): void {
}

function combobox_1015_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1015_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1015_Change(AvisFormContext $DLL): void {
}

function combobox_1015_DropDown(AvisFormContext $DLL): void {
}

function listbox_1016_Click(AvisFormContext $DLL): void {
}

function listbox_1016_DblClick(AvisFormContext $DLL): void {
}

function listbox_1016_GotFocus(AvisFormContext $DLL): void {
}

function listbox_1016_LostFocus(AvisFormContext $DLL): void {
}

function listbox_1016_MouseDown(AvisFormContext $DLL): void {
}

function listbox_1016_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1016_KeyDown(AvisFormContext $DLL): void {
}

function listbox_1016_Change(AvisFormContext $DLL): void {
}

function listbox_1016_Scroll(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_Click(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_DblClick(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_MouseDown(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_MouseUp(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_Change(AvisFormContext $DLL): void {
}

function button_1018_Click(AvisFormContext $DLL): void {
}

function button_1018_DblClick(AvisFormContext $DLL): void {
}

function button_1018_GotFocus(AvisFormContext $DLL): void {
}

function button_1018_LostFocus(AvisFormContext $DLL): void {
}

function button_1018_MouseDown(AvisFormContext $DLL): void {
}

function button_1018_MouseUp(AvisFormContext $DLL): void {
}

function button_1018_KeyDown(AvisFormContext $DLL): void {
}

function button_1019_Click(AvisFormContext $DLL): void {
}

function button_1019_DblClick(AvisFormContext $DLL): void {
}

function button_1019_GotFocus(AvisFormContext $DLL): void {
}

function button_1019_LostFocus(AvisFormContext $DLL): void {
}

function button_1019_MouseDown(AvisFormContext $DLL): void {
}

function button_1019_MouseUp(AvisFormContext $DLL): void {
}

function button_1019_KeyDown(AvisFormContext $DLL): void {
}

function button_1020_Click(AvisFormContext $DLL): void {
}

function button_1020_DblClick(AvisFormContext $DLL): void {
}

function button_1020_GotFocus(AvisFormContext $DLL): void {
}

function button_1020_LostFocus(AvisFormContext $DLL): void {
}

function button_1020_MouseDown(AvisFormContext $DLL): void {
}

function button_1020_MouseUp(AvisFormContext $DLL): void {
}

function button_1020_KeyDown(AvisFormContext $DLL): void {
}
