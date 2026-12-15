<?php
foreach (glob(__DIR__ . '/mods/*.php') ?: [] as $__mod) {
    require_once $__mod;
}

function Form_Load(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'Form_Load fired!');
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, and I have given it to you!", "Hello from Joe Tron", 64)');
}

function Form_Resize(AvisFormContext $ctx): void {
    $w = $ctx->vars['clientWidth'] ?? 0;
    $h = $ctx->vars['clientHeight'] ?? 0;
    $ctx->setText('static_1002', 'Form_Resize: ' . $w . ' x ' . $h);
}

function Form_Paint(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'Form_Paint fired!');
}

function Form_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1002', 'Form_KeyDown: VK ' . $vk);
}

function Form_Tick(AvisFormContext $ctx): void {
    $n = ($ctx->vars['ticks'] ?? 0) + 1;
    $ctx->vars['ticks'] = $n;
    if ($n % 60 === 0) {
        $ctx->setText('static_1002', 'Form_Tick alive: ' . $n);
    }
}

function Form_Unload(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'Form_Unload firing...');
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, Thanks for trying CVBPHP!", "Good Bye from Joe Tron", 64)');
}

function button_1001_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_Click fired!');
}

function button_1001_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_DblClick fired!');
}

function button_1001_GotFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_GotFocus fired!');
}

function button_1001_LostFocus(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_LostFocus fired!');
}

function button_1001_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_MouseDown fired!');
}

function button_1001_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'button_1001_MouseUp fired!');
}

function button_1001_KeyDown(AvisFormContext $ctx): void {
    $vk = $ctx->vars['keyCode'] ?? 0;
    $ctx->setText('static_1002', 'button_1001_KeyDown: VK ' . $vk);
}

function static_1002_Click(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'static_1002_Click fired!');
}

function static_1002_DblClick(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'static_1002_DblClick fired!');
}

function static_1002_MouseDown(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'static_1002_MouseDown fired!');
}

function static_1002_MouseUp(AvisFormContext $ctx): void {
    $ctx->setText('static_1002', 'static_1002_MouseUp fired!');
}
