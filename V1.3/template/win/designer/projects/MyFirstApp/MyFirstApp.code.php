<?php
foreach (glob(__DIR__ . '/mods/*.php') ?: [] as $__mod) {
    require_once $__mod;
}

// ==========================================
// 1. FORM LIFECYCLE & INPUT EVENTS
// ==========================================
function Form_Load(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'Form_Load fired!');
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, and I have given it to you!", "Hello from Joe Tron", 64)');
}

function Form_Resize(AvisFormContext $ctx): void {
    $w = $ctx->vars['clientWidth'] ?? 0;
    $h = $ctx->vars['clientHeight'] ?? 0;
    $ctx->setText('label_1001', 'Form_Resize: ' . $w . ' x ' . $h);
}

function Form_Paint(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'Form_Paint fired!');
}

function Form_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'Form_KeyDown: VK ' . $vk);
}

function Form_Tick(AvisFormContext $ctx): void {
    $n = ($ctx->vars['ticks'] ?? 0) + 1;
    $ctx->vars['ticks'] = $n;
    if ($n % 60 === 0) {
        $ctx->setText('label_1001', 'Form_Tick alive: ' . $n);
    }
}

function Form_Unload(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'Form_Unload firing...');
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, Thanks for trying CVBPHP!", "Good Bye from Joe Tron", 64)');
}

// ==========================================
// 2. COMMANDBUTTON EVENTS (button_1001)
// ==========================================
function button_1001_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_Click fired!');
}

function button_1001_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_DblClick fired!');
}

function button_1001_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_GotFocus fired!');
}

function button_1001_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_LostFocus fired!');
}

function button_1001_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_MouseDown fired!');
}

function button_1001_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1001_MouseUp fired!');
}

function button_1001_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'button_1001_KeyDown: VK ' . $vk);
}

// ==========================================
// 3. TEXTBOX EVENTS (edit_1002)
// ==========================================
function edit_1002_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_Click fired!');
}

function edit_1002_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_DblClick fired!');
}

function edit_1002_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_GotFocus fired!');
}

function edit_1002_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_LostFocus fired!');
}

function edit_1002_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_MouseDown fired!');
}

function edit_1002_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'edit_1002_MouseUp fired!');
}

function edit_1002_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'edit_1002_KeyDown: VK ' . $vk);
}

function edit_1002_Change(AvisFormContext $ctx): void {
    $val = $ctx->getText('edit_1002');
    $ctx->setText('label_1001', 'edit_1002_Change: ' . $val);
}

// ==========================================
// 4. LABEL EVENTS (label_1001)
// ==========================================
function label_1001_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'label_1001_Click fired!');
}

function label_1001_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'label_1001_DblClick fired!');
}

function label_1001_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'label_1001_MouseDown fired!');
}

function label_1001_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'label_1001_MouseUp fired!');
}

// ==========================================
// 5. CHECKBOX EVENTS (button_1003)
// ==========================================
function button_1003_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_Click (CheckBox) fired!');
}

function button_1003_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_DblClick fired!');
}

function button_1003_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_GotFocus fired!');
}

function button_1003_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_LostFocus fired!');
}

function button_1003_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_MouseDown fired!');
}

function button_1003_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'button_1003_MouseUp fired!');
}

function button_1003_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'button_1003_KeyDown: VK ' . $vk);
}

function button_1003_Change(AvisFormContext $ctx): void {
    $hChk = $ctx->ctrls->get('button_1003');
    $chk = ($hChk > 0) ? (int)$ctx->exec('SendMessageA(' . $hChk . ', 240, 0, 0)') : 0;
    $ctx->setText('label_1001', 'button_1003_Change: checked=' . $chk);
}

// ==========================================
// 6. COMBOBOX EVENTS (combobox_1004)
// ==========================================
function combobox_1004_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_Click fired!');
}

function combobox_1004_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_DblClick fired!');
}

function combobox_1004_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_GotFocus fired!');
}

function combobox_1004_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_LostFocus fired!');
}

function combobox_1004_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_MouseDown fired!');
}

function combobox_1004_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_MouseUp fired!');
}

function combobox_1004_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'combobox_1004_KeyDown: VK ' . $vk);
}

function combobox_1004_Change(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_Change fired!');
}

function combobox_1004_DropDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'combobox_1004_DropDown fired!');
}

// ==========================================
// 7. LISTBOX EVENTS (listbox_1005)
// ==========================================
function listbox_1005_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_Click fired!');
}

function listbox_1005_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_DblClick fired!');
}

function listbox_1005_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_GotFocus fired!');
}

function listbox_1005_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_LostFocus fired!');
}

function listbox_1005_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_MouseDown fired!');
}

function listbox_1005_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_MouseUp fired!');
}

function listbox_1005_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('label_1001', 'listbox_1005_KeyDown: VK ' . $vk);
}

function listbox_1005_Change(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_Change fired!');
}

function listbox_1005_Scroll(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'listbox_1005_Scroll fired!');
}

// ==========================================
// 8. PROGRESSBAR EVENTS (msctls_progress32_1006)
// ==========================================
function msctls_progress32_1006_Click(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'progress_1006_Click fired!');
}

function msctls_progress32_1006_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'progress_1006_DblClick fired!');
}

function msctls_progress32_1006_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'progress_1006_MouseDown fired!');
}

function msctls_progress32_1006_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'progress_1006_MouseUp fired!');
}

function msctls_progress32_1006_Change(AvisFormContext $ctx): void {
    $ctx->setText('label_1001', 'progress_1006_Change fired!');
}

function static_1003_Click(AvisFormContext $ctx): void {
}

function static_1003_DblClick(AvisFormContext $ctx): void {
}

function static_1003_MouseDown(AvisFormContext $ctx): void {
}

function static_1003_MouseUp(AvisFormContext $ctx): void {
}

function button_1004_Click(AvisFormContext $ctx): void {
}

function button_1004_DblClick(AvisFormContext $ctx): void {
}

function button_1004_GotFocus(AvisFormContext $ctx): void {
}

function button_1004_LostFocus(AvisFormContext $ctx): void {
}

function button_1004_MouseDown(AvisFormContext $ctx): void {
}

function button_1004_MouseUp(AvisFormContext $ctx): void {
}

function button_1004_KeyDown(AvisFormContext $ctx): void {
}

function button_1004_Change(AvisFormContext $ctx): void {
}

function combobox_1005_Click(AvisFormContext $ctx): void {
}

function combobox_1005_DblClick(AvisFormContext $ctx): void {
}

function combobox_1005_GotFocus(AvisFormContext $ctx): void {
}

function combobox_1005_LostFocus(AvisFormContext $ctx): void {
}

function combobox_1005_MouseDown(AvisFormContext $ctx): void {
}

function combobox_1005_MouseUp(AvisFormContext $ctx): void {
}

function combobox_1005_KeyDown(AvisFormContext $ctx): void {
}

function combobox_1005_Change(AvisFormContext $ctx): void {
}

function combobox_1005_DropDown(AvisFormContext $ctx): void {
}

function listbox_1006_Click(AvisFormContext $ctx): void {
}

function listbox_1006_DblClick(AvisFormContext $ctx): void {
}

function listbox_1006_GotFocus(AvisFormContext $ctx): void {
}

function listbox_1006_LostFocus(AvisFormContext $ctx): void {
}

function listbox_1006_MouseDown(AvisFormContext $ctx): void {
}

function listbox_1006_MouseUp(AvisFormContext $ctx): void {
}

function listbox_1006_KeyDown(AvisFormContext $ctx): void {
}

function listbox_1006_Change(AvisFormContext $ctx): void {
}

function listbox_1006_Scroll(AvisFormContext $ctx): void {
}

function msctls_progress32_1007_Click(AvisFormContext $ctx): void {
}

function msctls_progress32_1007_DblClick(AvisFormContext $ctx): void {
}

function msctls_progress32_1007_MouseDown(AvisFormContext $ctx): void {
}

function msctls_progress32_1007_MouseUp(AvisFormContext $ctx): void {
}

function msctls_progress32_1007_Change(AvisFormContext $ctx): void {
}
